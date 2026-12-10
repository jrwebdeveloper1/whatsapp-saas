<?php

namespace App\Jobs;

use App\Enums\CampaignStatus;
use App\Jobs\Middleware\EnsureModuleIsEnabled;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\Scopes\TenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchCampaignJob implements ShouldQueue
{
    use Queueable;

    public const BATCH_SIZE = 100;

    public int $tries = 3;

    public function __construct(
        public readonly int $campaignId,
        public readonly ?int $tenantId = null,
    ) {
        $this->onQueue('campaigns');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return $this->tenantId
            ? [new EnsureModuleIsEnabled('campaigns', $this->tenantId)]
            : [];
    }

    public function handle(): void
    {
        $campaign = Campaign::withoutGlobalScope(TenantScope::class)
            ->with('wabaAccount.tenant')
            ->find($this->campaignId);

        if (! $campaign || ! $campaign->wabaAccount?->tenant || $campaign->wabaAccount->tenant->isSuspended()) {
            return;
        }

        if (! in_array($campaign->status, [CampaignStatus::Draft, CampaignStatus::Scheduled, CampaignStatus::Running], true)) {
            return;
        }

        $campaign->forceFill([
            'status' => CampaignStatus::Running,
            'started_at' => $campaign->started_at ?? now(),
        ])->save();

        CampaignMessage::withoutGlobalScope(TenantScope::class)
            ->where('campaign_id', $campaign->id)
            ->where('status', 'pending')
            ->orderBy('id')
            ->chunkById(self::BATCH_SIZE, function ($messages) use ($campaign): void {
                SendCampaignBatchJob::dispatch(
                    $campaign->id,
                    $messages->pluck('id')->all(),
                    $campaign->tenant_id,
                )->onQueue('campaigns');
            });
    }
}
