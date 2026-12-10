<?php

namespace App\Jobs;

use App\Enums\CampaignStatus;
use App\Enums\TenantRole;
use App\Exceptions\WhatsAppApiException;
use App\Jobs\Middleware\EnsureModuleIsEnabled;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\Contact;
use App\Models\Scopes\TenantScope;
use App\Notifications\LowBalanceCampaignPausedNotification;
use App\Services\AuditLogger;
use App\Services\Billing\WalletService;
use App\Services\ModuleManager;
use App\Services\WhatsApp\TokenBucketLimiter;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

class SendCampaignBatchJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * Transient Meta rate-limit error codes (exponential backoff).
     */
    private const TRANSIENT_ERROR_CODES = [131056, 130429];

    /**
     * Permanent Meta delivery/template error codes (fail immediately).
     */
    private const PERMANENT_ERROR_CODES = [131026, 132001];

    /**
     * @param  array<int, int>  $campaignMessageIds
     */
    public function __construct(
        public readonly int $campaignId,
        public readonly array $campaignMessageIds,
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

    public function handle(
        WhatsAppManager $whatsAppManager,
        TokenBucketLimiter $rateLimiter,
        WalletService $walletService,
        ModuleManager $moduleManager,
        AuditLogger $auditLogger,
    ): void {
        $campaign = Campaign::withoutGlobalScope(TenantScope::class)
            ->with(['wabaAccount.tenant', 'template', 'mediaCache'])
            ->find($this->campaignId);

        if (! $campaign || ! $campaign->wabaAccount || ! $campaign->template || ! $campaign->wabaAccount->tenant || $campaign->wabaAccount->tenant->isSuspended()) {
            return;
        }

        $account = $campaign->wabaAccount;
        $tenant = $account->tenant;
        $template = $campaign->template;
        $billingEnabled = $tenant && $moduleManager->isEnabled('billing_invoicing', $tenant);

        $messages = CampaignMessage::withoutGlobalScope(TenantScope::class)
            ->with('contact')
            ->whereIn('id', $this->campaignMessageIds)
            ->where('status', 'pending')
            ->orderBy('id')
            ->get();

        $driver = $whatsAppManager->driver($account);

        foreach ($messages as $campaignMessage) {
            // Re-check live campaign status before each message
            if ($campaign->fresh()?->status !== CampaignStatus::Running) {
                return;
            }

            $contact = $campaignMessage->contact;
            if (! $contact || $contact->opted_out_at !== null || ! $contact->opted_in) {
                $campaignMessage->forceFill([
                    'status' => 'failed',
                    'error_message' => 'Contact opted out before dispatch.',
                    'failed_at' => now(),
                ])->save();
                $campaign->increment('failed_count');
                continue;
            }

            if (! $rateLimiter->acquire($account)) {
                $this->release(1);

                return;
            }

            if ($billingEnabled && ! $walletService->atomicDeduct($tenant)) {
                $campaign->forceFill([
                    'status' => CampaignStatus::PausedLowBalance,
                    'paused_reason' => 'Auto-paused: Workspace wallet balance reached zero.',
                    'paused_at' => now(),
                ])->save();

                $recipients = $tenant->users()
                    ->wherePivotIn('role', [TenantRole::TenantOwner->value, TenantRole::Admin->value])
                    ->get();

                if ($recipients->isNotEmpty()) {
                    Notification::send($recipients, new LowBalanceCampaignPausedNotification($campaign));
                }

                $auditLogger->log(
                    action: 'campaign.paused_low_balance',
                    auditable: $campaign,
                    tenantId: $tenant->id,
                );

                return;
            }

            $components = $this->buildComponents($campaign, $contact);

            try {
                $response = $driver->sendTemplateMessage(
                    to: $contact->wa_id,
                    templateName: $template->name,
                    languageCode: $template->language,
                    components: $components,
                );

                $wamid = $response['messages'][0]['id'] ?? null;

                $campaignMessage->forceFill([
                    'status' => 'sent',
                    'wamid' => $wamid,
                    'attempts' => $campaignMessage->attempts + 1,
                    'sent_at' => now(),
                ])->save();

                $campaign->increment('sent_count');
            } catch (WhatsAppApiException $e) {
                $code = $e->metaErrorCode;

                if ($code !== null && in_array($code, self::TRANSIENT_ERROR_CODES, true)) {
                    $campaignMessage->increment('attempts');
                    $delay = min(300, (2 ** max(1, $this->attempts())) * 5);
                    $this->release($delay);

                    return;
                }

                $campaignMessage->forceFill([
                    'status' => 'failed',
                    'error_code' => $code,
                    'error_message' => $e->getMessage(),
                    'attempts' => $campaignMessage->attempts + 1,
                    'failed_at' => now(),
                ])->save();

                $campaign->increment('failed_count');

                if ($code !== null && in_array($code, self::PERMANENT_ERROR_CODES, true)) {
                    continue;
                }
            }
        }

        $remainingPending = CampaignMessage::withoutGlobalScope(TenantScope::class)
            ->where('campaign_id', $campaign->id)
            ->where('status', 'pending')
            ->exists();

        if (! $remainingPending && $campaign->fresh()?->status === CampaignStatus::Running) {
            $campaign->forceFill([
                'status' => CampaignStatus::Completed,
                'completed_at' => now(),
            ])->save();
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildComponents(Campaign $campaign, Contact $contact): array
    {
        $components = [];
        $mapping = $campaign->variable_mapping_json ?? [];

        if ($campaign->mediaCache && ! empty($campaign->mediaCache->meta_media_id)) {
            $mime = strtolower((string) $campaign->mediaCache->mime_type);
            $headerType = match (true) {
                str_starts_with($mime, 'image/') => 'image',
                str_starts_with($mime, 'video/') => 'video',
                default => 'document',
            };

            $components[] = [
                'type' => 'header',
                'parameters' => [[
                    'type' => $headerType,
                    $headerType => ['id' => $campaign->mediaCache->meta_media_id],
                ]],
            ];
        }

        if (! empty($mapping['body']) && is_array($mapping['body'])) {
            $params = [];
            foreach ($mapping['body'] as $source) {
                [$field, $fallback] = array_pad(explode('|', (string) $source, 2), 2, 'Customer');

                $resolved = match (trim($field)) {
                    'contact.name' => $contact->name ?: ($contact->profile_name ?: ''),
                    'contact.phone_e164' => $contact->phone_e164 ?: $contact->wa_id,
                    default => trim($field),
                };

                $value = trim((string) $resolved) !== '' ? (string) $resolved : (trim($fallback) !== '' ? trim($fallback) : 'Customer');
                $params[] = ['type' => 'text', 'text' => $value];
            }

            if ($params !== []) {
                $components[] = [
                    'type' => 'body',
                    'parameters' => $params,
                ];
            }
        }

        return $components;
    }
}
