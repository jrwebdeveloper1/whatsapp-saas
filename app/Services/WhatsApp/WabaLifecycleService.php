<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppClientInterface;
use App\Enums\HistorySyncStatus;
use App\Enums\WabaConnectionMode;
use App\Enums\WabaQualityRating;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WabaAccount;
use App\Services\AuditLogger;
use App\Services\ModuleManager;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class WabaLifecycleService
{
    public function __construct(
        private readonly WhatsAppClientInterface $whatsApp,
        private readonly WhatsAppManager $whatsAppManager,
        private readonly ModuleManager $moduleManager,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Test credentials against Meta Graph API and sync phone metadata.
     *
     * @return array<string, mixed>
     */
    public function testAndSyncAccount(WabaAccount $account, ?User $actor = null): array
    {
        $profile = $this->whatsAppManager->driver($account)->testConnection();

        $quality = WabaQualityRating::tryFrom((string) ($profile['quality_rating'] ?? ''));

        $account->forceFill([
            'display_phone' => $profile['display_phone_number'] ?? $account->display_phone,
            'quality_rating' => $quality ?? $account->quality_rating,
            'messaging_tier' => $profile['messaging_limit_tier'] ?? $account->messaging_tier,
        ])->save();

        $this->auditLogger->log(
            action: 'waba.connection_tested',
            auditable: $account,
            newValues: [
                'display_phone' => $account->display_phone,
                'quality_rating' => $account->quality_rating?->value,
                'messaging_tier' => $account->messaging_tier,
            ],
            tenantId: $account->tenant_id,
            userId: $actor?->id,
        );

        return $profile;
    }

    /**
     * Complete Meta Embedded Signup v4 (Tech Provider + optional Coexistence).
     */
    public function completeEmbeddedSignup(
        Tenant $tenant,
        string $code,
        string $wabaId,
        string $phoneNumberId,
        bool $isCoexistence = false,
        ?User $actor = null,
    ): WabaAccount {
        if ($isCoexistence && ! $this->moduleManager->isEnabled('coexistence', $tenant)) {
            throw new RuntimeException('The Coexistence module is not enabled for this workspace.');
        }

        $tokenPayload = $this->whatsApp->exchangeCodeForToken($code);
        $accessToken = $tokenPayload['access_token'] ?? null;

        if (empty($accessToken)) {
            throw new RuntimeException('Meta OAuth token exchange did not return an access_token.');
        }

        $mode = $isCoexistence
            ? WabaConnectionMode::TechProviderCoexistence
            : WabaConnectionMode::TechProviderCloudApi;

        $account = WabaAccount::withoutGlobalScope(TenantScope::class)->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'phone_number_id' => $phoneNumberId,
            ],
            [
                'waba_id' => $wabaId,
                'connection_mode' => $mode,
                'access_token' => $accessToken,
                'history_sync_status' => $isCoexistence ? HistorySyncStatus::Pending : null,
                'history_sync_progress' => 0,
                'last_app_echo_at' => $isCoexistence ? now() : null,
                'is_active' => true,
            ]
        );

        $driver = $this->whatsAppManager->driver($account);
        $driver->subscribeWebhooks($wabaId);

        if ($isCoexistence) {
            $driver->triggerCoexistenceSync('smb_app_state_sync');
            $driver->triggerCoexistenceSync('history');

            $account->forceFill([
                'history_sync_status' => HistorySyncStatus::Syncing,
            ])->save();
        }

        try {
            $this->testAndSyncAccount($account, $actor);
        } catch (Throwable) {
            // Non-fatal during initial signup if Meta phone metadata is still propagating.
        }

        $this->auditLogger->log(
            action: 'waba.embedded_signup_completed',
            auditable: $account,
            newValues: [
                'connection_mode' => $mode->value,
                'waba_id' => $wabaId,
                'phone_number_id' => $phoneNumberId,
                'is_coexistence' => $isCoexistence,
            ],
            tenantId: $tenant->id,
            userId: $actor?->id,
        );

        return $account->fresh();
    }

    /**
     * Graduate a Coexistence WABA account to Full Cloud API while preserving all synced data.
     */
    public function graduateToCloudApi(WabaAccount $account, ?User $actor = null): WabaAccount
    {
        if ($account->connection_mode !== WabaConnectionMode::TechProviderCoexistence) {
            throw new InvalidArgumentException('Only Coexistence accounts can graduate to Full Cloud API.');
        }

        $oldMode = $account->connection_mode->value;

        $account->forceFill([
            'connection_mode' => WabaConnectionMode::TechProviderCloudApi,
            'coexistence_alert_day10_sent_at' => null,
            'coexistence_alert_day13_sent_at' => null,
        ])->save();

        $this->auditLogger->log(
            action: 'waba.graduated_to_cloud_api',
            auditable: $account,
            oldValues: ['connection_mode' => $oldMode],
            newValues: ['connection_mode' => WabaConnectionMode::TechProviderCloudApi->value],
            metadata: [
                'preserved_history_sync_status' => $account->history_sync_status?->value,
                'preserved_waba_id' => $account->waba_id,
                'preserved_phone_number_id' => $account->phone_number_id,
            ],
            tenantId: $account->tenant_id,
            userId: $actor?->id,
        );

        return $account->fresh();
    }
}
