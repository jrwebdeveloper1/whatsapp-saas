<?php

namespace App\Jobs;

use App\Models\FailedWebhook;
use App\Models\Scopes\TenantScope;
use App\Models\WabaAccount;
use App\Services\WhatsApp\WebhookEventProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessMetaWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly array $payload,
        public readonly string $targetQueue = 'webhooks-realtime',
    ) {}

    public function handle(WebhookEventProcessor $processor): void
    {
        $processor->process($this->payload);
    }

    public function failed(?Throwable $exception): void
    {
        $account = $this->resolveAccount();

        FailedWebhook::create([
            'tenant_id' => $account?->tenant_id,
            'waba_account_id' => $account?->id,
            'queue' => $this->targetQueue,
            'job_class' => static::class,
            'payload_json' => $this->payload,
            'exception_message' => $exception?->getMessage() ?? 'Unknown webhook processing failure',
            'exception_trace' => $exception?->getTraceAsString(),
            'attempts' => $this->attempts(),
            'status' => 'failed',
            'failed_at' => now(),
        ]);
    }

    private function resolveAccount(): ?WabaAccount
    {
        foreach ($this->payload['entry'] ?? [] as $entry) {
            $wabaId = (string) ($entry['id'] ?? '');
            foreach ($entry['changes'] ?? [] as $change) {
                $phoneId = $change['value']['metadata']['phone_number_id'] ?? null;
                if ($phoneId) {
                    $acc = WabaAccount::withoutGlobalScope(TenantScope::class)
                        ->where('phone_number_id', (string) $phoneId)
                        ->first();
                    if ($acc) {
                        return $acc;
                    }
                }
            }
            if ($wabaId !== '') {
                $acc = WabaAccount::withoutGlobalScope(TenantScope::class)
                    ->where('waba_id', $wabaId)
                    ->first();
                if ($acc) {
                    return $acc;
                }
            }
        }

        return null;
    }
}
