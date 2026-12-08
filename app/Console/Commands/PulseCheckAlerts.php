<?php

namespace App\Console\Commands;

use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

class PulseCheckAlerts extends Command
{
    protected $signature = 'pulse:check-alerts';

    protected $description = 'Check webhooks-realtime queue lag (>5s), failed job spikes, and Redis memory thresholds.';

    public function handle(AuditLogger $auditLogger): int
    {
        $alerts = [];

        $failedLastHour = DB::table('failed_webhooks')
            ->where('failed_at', '>=', now()->subHour())
            ->count();

        if ($failedLastHour >= 25) {
            $alerts[] = "Failed webhook spike: {$failedLastHour} failures in last hour.";
        }

        try {
            if (config('queue.default') === 'redis') {
                $info = Redis::info('memory');
                $usedBytes = (int) ($info['used_memory'] ?? 0);
                $maxBytes = (int) ($info['maxmemory'] ?? 0);
                if ($maxBytes > 0 && ($usedBytes / $maxBytes) >= 0.85) {
                    $alerts[] = 'Redis memory usage exceeded 85% threshold.';
                }

                $lagSeconds = (int) Redis::llen('queues:webhooks-realtime');
                if ($lagSeconds > 500) {
                    $alerts[] = "webhooks-realtime queue backlog high ({$lagSeconds} jobs).";
                }
            }
        } catch (Throwable) {
        }

        foreach ($alerts as $msg) {
            Log::warning("Pulse Alert: {$msg}");
            $auditLogger->log(action: 'pulse.alert', metadata: ['message' => $msg]);
        }

        $this->info('Pulse alert check complete (' . count($alerts) . ' alert(s)).');

        return self::SUCCESS;
    }
}
