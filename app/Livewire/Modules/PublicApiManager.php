<?php

namespace App\Livewire\Modules;

use App\Jobs\DeliverTenantWebhookJob;
use App\Models\TenantApiKey;
use App\Models\TenantWebhookDelivery;
use App\Models\TenantWebhookEndpoint;
use App\Services\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Public API & Webhooks — PulseWA')]
class PublicApiManager extends Component
{
    public string $keyName = '';

    public int $rateLimit = 60;

    /**
     * @var array<int, string>
     */
    public array $selectedScopes = ['messages:send', 'messages:read', 'templates:read', 'contacts:write'];

    public ?string $newlyCreatedKey = null;

    public string $webhookUrl = '';

    /**
     * @var array<int, string>
     */
    public array $selectedEvents = ['message.received', 'message.status', 'message.echo', 'bot.handoff'];

    public function createApiKey(TenantContext $tenantContext): void
    {
        $this->validate([
            'keyName' => ['required', 'string', 'max:100'],
            'rateLimit' => ['required', 'integer', 'min:1', 'max:10000'],
            'selectedScopes' => ['required', 'array', 'min:1'],
        ]);

        $tenant = $tenantContext->getTenant();
        [, $plain] = TenantApiKey::issue($tenant->id, trim($this->keyName), $this->selectedScopes, $this->rateLimit);

        $this->newlyCreatedKey = $plain;
        $this->reset(['keyName']);
    }

    public function revokeApiKey(int $id, TenantContext $tenantContext): void
    {
        $key = TenantApiKey::forTenant($tenantContext->getTenant())->findOrFail($id);
        $key->forceFill(['is_active' => false])->save();
    }

    public function createWebhookEndpoint(TenantContext $tenantContext): void
    {
        $this->validate([
            'webhookUrl' => ['required', 'url', 'max:512'],
            'selectedEvents' => ['required', 'array', 'min:1'],
        ]);

        TenantWebhookEndpoint::create([
            'tenant_id' => $tenantContext->getTenant()->id,
            'url' => trim($this->webhookUrl),
            'events_json' => $this->selectedEvents,
            'is_active' => true,
        ]);

        $this->reset(['webhookUrl']);
    }

    public function retryDelivery(int $id, TenantContext $tenantContext): void
    {
        $delivery = TenantWebhookDelivery::forTenant($tenantContext->getTenant())->findOrFail($id);
        $delivery->forceFill(['status' => 'pending'])->save();
        DeliverTenantWebhookJob::dispatch($delivery->id);
    }

    public function render(TenantContext $tenantContext)
    {
        $tenant = $tenantContext->getTenant();

        return view('livewire.modules.public-api-manager', [
            'apiKeys' => TenantApiKey::forTenant($tenant)->latest('id')->get(),
            'endpoints' => TenantWebhookEndpoint::forTenant($tenant)->latest('id')->get(),
            'deliveries' => TenantWebhookDelivery::forTenant($tenant)->with('endpoint')->latest('id')->limit(25)->get(),
        ])->layoutData(['header' => 'Public API & Webhooks']);
    }
}
