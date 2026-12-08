<?php

namespace App\Livewire\Modules;

use App\Enums\CampaignStatus;
use App\Jobs\DispatchCampaignJob;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\Contact;
use App\Models\ContactSegment;
use App\Models\MediaCache;
use App\Models\WabaAccount;
use App\Models\WhatsAppTemplate;
use App\Services\AuditLogger;
use App\Services\TenantContext;
use App\Services\WhatsApp\MediaCacheService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
#[Title('Broadcast Campaigns — PulseWA')]
class CampaignWizard extends Component
{
    use WithFileUploads;

    public int $step = 1;

    // Step 1: Number & Audience
    public string $name = '';

    public ?int $wabaAccountId = null;

    public ?int $segmentId = null;

    // Step 2: Template, Variables & Cached Media
    public ?int $templateId = null;

    /**
     * @var array<int, string>
     */
    public array $bodyMapping = [];

    public ?int $mediaCacheId = null;

    public $mediaFile = null;

    // Step 3: Schedule / Send
    public string $sendMode = 'now';

    public string $scheduledAt = '';

    public bool $dripEnabled = false;

    public function dailyTierLimit(?WabaAccount $account): int
    {
        return match (strtoupper((string) ($account?->messaging_tier ?? 'TIER_250'))) {
            'TIER_1K' => 1_000,
            'TIER_10K' => 10_000,
            'TIER_100K' => 100_000,
            'UNLIMITED' => 1_000_000,
            default => 250,
        };
    }

    public function mount(TenantContext $tenantContext): void
    {
        $tenant = $tenantContext->getTenant();
        $first = $tenant ? WabaAccount::forTenant($tenant)->where('is_active', true)->first() : null;
        $this->wabaAccountId = $first?->id;
    }

    public function nextStep(TenantContext $tenantContext): void
    {
        if ($this->step === 1) {
            $this->validate([
                'name' => ['required', 'string', 'max:120'],
                'wabaAccountId' => ['required', 'integer'],
            ]);
            $this->step = 2;
        } elseif ($this->step === 2) {
            $this->validate([
                'templateId' => ['required', 'integer'],
            ]);
            $this->step = 3;
        }
    }

    public function previousStep(): void
    {
        if ($this->step > 1) {
            $this->step--;
        }
    }

    public function launchCampaign(
        TenantContext $tenantContext,
        MediaCacheService $mediaCacheService,
        AuditLogger $auditLogger,
    ): void {
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'wabaAccountId' => ['required', 'integer'],
            'templateId' => ['required', 'integer'],
            'sendMode' => ['required', 'in:now,later'],
            'scheduledAt' => [$this->sendMode === 'later' ? 'required' : 'nullable', 'date'],
        ]);

        $tenant = $tenantContext->getTenant();
        $account = WabaAccount::forTenant($tenant)->findOrFail($this->wabaAccountId);
        $template = WhatsAppTemplate::forTenant($tenant)->findOrFail($this->templateId);

        if ($this->mediaFile) {
            $contents = file_get_contents($this->mediaFile->getRealPath());
            $mime = $this->mediaFile->getMimeType() ?: 'application/octet-stream';
            $cached = $mediaCacheService->getOrUploadMediaId(
                $account,
                $contents,
                $mime,
                $this->mediaFile->getClientOriginalName()
            );
            $this->mediaCacheId = $cached->id;
        }

        $audienceQuery = $this->eligibleAudienceQuery($tenant->id);
        $totalCount = (clone $audienceQuery)->count();

        $isScheduled = $this->sendMode === 'later' && $this->scheduledAt !== '';
        $scheduledTime = $isScheduled ? Carbon::parse($this->scheduledAt) : null;

        $campaign = Campaign::create([
            'tenant_id' => $tenant->id,
            'waba_account_id' => $account->id,
            'template_id' => $template->id,
            'segment_id' => $this->segmentId,
            'media_cache_id' => $this->mediaCacheId,
            'variable_mapping_json' => ['body' => array_values($this->bodyMapping)],
            'name' => trim($this->name),
            'status' => $isScheduled ? CampaignStatus::Scheduled : CampaignStatus::Running,
            'scheduled_at' => $scheduledTime,
            'started_at' => $isScheduled ? null : now(),
            'total_count' => $totalCount,
        ]);

        $audienceQuery->select(['id'])->chunkById(500, function ($contacts) use ($campaign, $tenant, $account): void {
            $now = now();
            $rows = [];
            foreach ($contacts as $c) {
                $rows[] = [
                    'tenant_id' => $tenant->id,
                    'campaign_id' => $campaign->id,
                    'contact_id' => $c->id,
                    'waba_account_id' => $account->id,
                    'status' => 'pending',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            CampaignMessage::insert($rows);
        });

        $dailyLimit = $this->dailyTierLimit($account);
        if ($this->dripEnabled && $totalCount > $dailyLimit) {
            $days = (int) ceil($totalCount / $dailyLimit);
            $baseTime = $scheduledTime ?? now();
            for ($d = 0; $d < $days; $d++) {
                $job = DispatchCampaignJob::dispatch($campaign->id, $tenant->id)->onQueue('campaigns');
                if ($d > 0 || $baseTime->isFuture()) {
                    $job->delay($baseTime->copy()->addDays($d));
                }
            }
        } else {
            $job = DispatchCampaignJob::dispatch($campaign->id, $tenant->id)->onQueue('campaigns');
            if ($scheduledTime && $scheduledTime->isFuture()) {
                $job->delay($scheduledTime);
            }
        }

        $auditLogger->log(
            action: 'campaign.launched',
            auditable: $campaign,
            newValues: ['total_count' => $totalCount, 'status' => $campaign->status->value],
            tenantId: $tenant->id,
            userId: auth()->id(),
        );

        $this->reset(['name', 'segmentId', 'templateId', 'bodyMapping', 'mediaCacheId', 'mediaFile', 'scheduledAt']);
        $this->sendMode = 'now';
        $this->step = 1;

        $this->dispatch('toast', [
            'title' => $isScheduled ? 'Campaign scheduled' : 'Campaign launched',
            'message' => "Queued {$totalCount} recipient(s) on the campaigns queue.",
            'type' => 'success',
        ]);
    }

    public function togglePause(int $campaignId, TenantContext $tenantContext): void
    {
        $campaign = Campaign::forTenant($tenantContext->getTenant())->findOrFail($campaignId);

        if ($campaign->status === CampaignStatus::Running) {
            $campaign->forceFill([
                'status' => CampaignStatus::Paused,
                'paused_reason' => 'Manually paused',
                'paused_at' => now(),
            ])->save();
        } elseif ($campaign->status->isPaused()) {
            $campaign->forceFill([
                'status' => CampaignStatus::Running,
                'paused_reason' => null,
                'paused_at' => null,
            ])->save();

            DispatchCampaignJob::dispatch($campaign->id, $campaign->tenant_id)->onQueue('campaigns');
        }
    }

    private function eligibleAudienceQuery(int $tenantId): Builder
    {
        $query = Contact::forTenant($tenantId)
            ->where('opted_in', true)
            ->whereNull('opted_out_at')
            ->whereNull('anonymized_at');

        if ($this->segmentId) {
            $segment = ContactSegment::forTenant($tenantId)->find($this->segmentId);
            if ($segment) {
                $segment->applyToQuery($query);
            }
        }

        return $query;
    }

    public function render(TenantContext $tenantContext)
    {
        $tenant = $tenantContext->getTenant();
        $selectedAccount = ($tenant && $this->wabaAccountId)
            ? WabaAccount::forTenant($tenant)->find($this->wabaAccountId)
            : null;
        $eligibleCount = $tenant ? $this->eligibleAudienceQuery($tenant->id)->count() : 0;
        $dailyLimit = $this->dailyTierLimit($selectedAccount);

        return view('livewire.modules.campaign-wizard', [
            'accounts' => WabaAccount::forTenant($tenant)->where('is_active', true)->get(),
            'segments' => ContactSegment::forTenant($tenant)->latest('id')->get(),
            'templates' => WhatsAppTemplate::forTenant($tenant)->latest('id')->get(),
            'cachedMedia' => MediaCache::forTenant($tenant)->where('expires_at', '>', now())->latest('id')->get(),
            'eligibleCount' => $eligibleCount,
            'dailyLimit' => $dailyLimit,
            'exceedsDailyTier' => $eligibleCount > $dailyLimit,
            'campaigns' => Campaign::forTenant($tenant)->with(['wabaAccount', 'template'])->latest('id')->limit(25)->get(),
        ])->layoutData(['header' => 'Broadcast Campaigns']);
    }
}
