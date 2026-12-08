<?php

namespace App\Services\Webhooks;

use App\Jobs\DeliverTenantWebhookJob;
use App\Models\Scopes\TenantScope;
use App\Models\TenantWebhookDelivery;
use App\Models\TenantWebhookEndpoint;
use App\Services\ModuleManager;

class OutboundWebhookDispatcher
{
    public function __construct(
        private readonly ModuleManager $moduleManager,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function dispatch(int $tenantId, string $event, array $payload): void
    {
        if (! $this->moduleManager->isEnabled('public_api', $tenantId)) {
            return;
        }

        $endpoints = TenantWebhookEndpoint::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->get();

        foreach ($endpoints as $endpoint) {
            if (! $endpoint->subscribesTo($event)) {
                continue;
            }

            $delivery = TenantWebhookDelivery::withoutGlobalScope(TenantScope::class)->create([
                'tenant_id' => $tenantId,
                'endpoint_id' => $endpoint->id,
                'event' => $event,
                'payload_json' => [
                    'event' => $event,
                    'timestamp' => now()->toIso8601String(),
                    'data' => $payload,
                ],
                'status' => 'pending',
            ]);

            DeliverTenantWebhookJob::dispatch($delivery->id);
        }
    }
}
