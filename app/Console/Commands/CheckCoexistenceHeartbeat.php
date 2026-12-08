<?php

namespace App\Console\Commands;

use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Models\Scopes\TenantScope;
use App\Models\WabaAccount;
use App\Notifications\CoexistenceHeartbeatAlert;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class CheckCoexistenceHeartbeat extends Command
{
    protected $signature = 'coexistence:check-heartbeat';

    protected $description = 'Alert tenants at Day 10 and Day 13 when Coexistence last_app_echo_at is stale before Meta\'s 14-day link expiration.';

    public function handle(AuditLogger $auditLogger): int
    {
        $accounts = WabaAccount::withoutGlobalScope(TenantScope::class)
            ->with('tenant')
            ->where('connection_mode', WabaConnectionMode::TechProviderCoexistence)
            ->where('is_active', true)
            ->get();

        $day10Count = 0;
        $day13Count = 0;

        foreach ($accounts as $account) {
            $daysStale = $account->daysSinceLastEcho();

            if ($daysStale === null || $daysStale < 10) {
                continue;
            }

            if ($daysStale >= 13 && $account->coexistence_alert_day13_sent_at === null) {
                $this->notifyTenantAdmins($account, 13, $daysStale, $auditLogger);
                $account->forceFill(['coexistence_alert_day13_sent_at' => now()])->save();
                $day13Count++;
            } elseif ($daysStale >= 10 && $daysStale < 13 && $account->coexistence_alert_day10_sent_at === null) {
                $this->notifyTenantAdmins($account, 10, $daysStale, $auditLogger);
                $account->forceFill(['coexistence_alert_day10_sent_at' => now()])->save();
                $day10Count++;
            }
        }

        $this->info("Coexistence heartbeat check complete: {$day10Count} Day-10 alerts, {$day13Count} Day-13 alerts sent.");

        return self::SUCCESS;
    }

    private function notifyTenantAdmins(WabaAccount $account, int $day, int $daysStale, AuditLogger $auditLogger): void
    {
        $recipients = $account->tenant
            ? $account->tenant->users()
                ->wherePivotIn('role', [TenantRole::TenantOwner->value, TenantRole::Admin->value])
                ->get()
            : collect();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new CoexistenceHeartbeatAlert($account, $day));
        }

        $auditLogger->log(
            action: 'coexistence.heartbeat_alert',
            auditable: $account,
            metadata: [
                'alert_day' => $day,
                'days_stale' => $daysStale,
                'recipients_count' => $recipients->count(),
            ],
            tenantId: $account->tenant_id,
        );
    }
}
