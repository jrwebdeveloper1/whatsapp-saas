<?php

namespace App\Jobs;

use App\Models\Scopes\TenantScope;
use App\Models\TenantWebhookDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Throwable;

class DeliverTenantWebhookJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(
        public readonly int $deliveryId,
    ) {}

    public function handle(): void
    {
        $delivery = TenantWebhookDelivery::withoutGlobalScope(TenantScope::class)
            ->with('endpoint')
            ->find($this->deliveryId);

        if (! $delivery || ! $delivery->endpoint || ! $delivery->endpoint->is_active) {
            return;
        }

        $endpoint = $delivery->endpoint;
        $jsonBody = json_encode($delivery->payload_json, JSON_UNESCAPED_SLASHES) ?: '{}';
        $signature = 'sha256=' . hash_hmac('sha256', $jsonBody, (string) $endpoint->secret);
        $attemptNumber = $delivery->attempts + 1;

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'X-Webhook-Signature' => $signature,
                    'X-Webhook-Event' => $delivery->event,
                    'Content-Type' => 'application/json',
                ])
                ->withBody($jsonBody, 'application/json')
                ->post($endpoint->url);

            if ($response->successful()) {
                $delivery->forceFill([
                    'status' => 'delivered',
                    'http_status' => $response->status(),
                    'response_body' => substr($response->body(), 0, 1000),
                    'attempts' => $attemptNumber,
                    'delivered_at' => now(),
                    'next_retry_at' => null,
                ])->save();

                return;
            }

            $this->scheduleRetryOrFail($delivery, $attemptNumber, $response->status(), $response->body());
        } catch (Throwable $e) {
            $this->scheduleRetryOrFail($delivery, $attemptNumber, null, $e->getMessage());
        }
    }

    private function scheduleRetryOrFail(
        TenantWebhookDelivery $delivery,
        int $attemptNumber,
        ?int $httpStatus,
        string $responseBody,
    ): void {
        if ($attemptNumber < $this->tries) {
            $delay = min(600, (2 ** $attemptNumber) * 10);

            $delivery->forceFill([
                'status' => 'pending',
                'http_status' => $httpStatus,
                'response_body' => substr($responseBody, 0, 1000),
                'attempts' => $attemptNumber,
                'next_retry_at' => now()->addSeconds($delay),
            ])->save();

            $this->release($delay);

            return;
        }

        $delivery->forceFill([
            'status' => 'failed',
            'http_status' => $httpStatus,
            'response_body' => substr($responseBody, 0, 1000),
            'attempts' => $attemptNumber,
            'next_retry_at' => null,
        ])->save();
    }
}
