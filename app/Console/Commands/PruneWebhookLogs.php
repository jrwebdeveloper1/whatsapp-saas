<?php

namespace App\Console\Commands;

use App\Models\WebhookLog;
use Illuminate\Console\Command;

class PruneWebhookLogs extends Command
{
    protected $signature = 'logs:prune-webhooks {--days=45 : Delete webhook logs older than this many days}';

    protected $description = 'Archive/delete webhook_logs older than 45 days for data retention compliance.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = WebhookLog::where('received_at', '<', $cutoff)->delete();

        $this->info("Pruned {$deleted} webhook log(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
