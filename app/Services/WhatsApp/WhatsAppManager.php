<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppClientInterface;
use App\Models\Tenant;
use App\Models\WabaAccount;
use App\Services\TenantContext;
use RuntimeException;

class WhatsAppManager
{
    public function __construct(
        private readonly WhatsAppClientInterface $client,
        private readonly TenantContext $tenantContext,
    ) {}

    public function driver(WabaAccount $account): WhatsAppClientInterface
    {
        return $this->client->forAccount($account);
    }

    public function forTenant(?Tenant $tenant = null): WhatsAppClientInterface
    {
        $tenantId = $tenant?->id ?? $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('No active tenant available to resolve a WabaAccount.');
        }

        $account = WabaAccount::forTenant($tenantId)
            ->where('is_active', true)
            ->latest('id')
            ->first();

        if (! $account) {
            throw new RuntimeException("No active WabaAccount found for tenant [{$tenantId}].");
        }

        return $this->driver($account);
    }
}
