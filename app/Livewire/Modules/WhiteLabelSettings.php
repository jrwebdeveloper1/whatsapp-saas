<?php

namespace App\Livewire\Modules;

use App\Services\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('White-Label Branding — PulseWA')]
class WhiteLabelSettings extends Component
{
    public string $domain = '';

    public string $brandName = '';

    public string $logoUrl = '';

    public string $faviconUrl = '';

    public string $mailFromAddress = '';

    public string $mailFromName = '';

    public function mount(TenantContext $tenantContext): void
    {
        $tenant = $tenantContext->getTenant();
        $wl = $tenant?->settings_json['white_label'] ?? [];

        $this->domain = (string) ($tenant?->domain ?? '');
        $this->brandName = (string) ($wl['brand_name'] ?? $tenant?->name ?? '');
        $this->logoUrl = (string) ($wl['logo_url'] ?? '');
        $this->faviconUrl = (string) ($wl['favicon_url'] ?? '');
        $this->mailFromAddress = (string) ($wl['mail_from_address'] ?? '');
        $this->mailFromName = (string) ($wl['mail_from_name'] ?? '');
    }

    public function save(TenantContext $tenantContext): void
    {
        $this->validate([
            'domain' => ['nullable', 'string', 'max:255'],
            'brandName' => ['required', 'string', 'max:120'],
            'logoUrl' => ['nullable', 'url', 'max:512'],
            'faviconUrl' => ['nullable', 'url', 'max:512'],
            'mailFromAddress' => ['nullable', 'email', 'max:255'],
            'mailFromName' => ['nullable', 'string', 'max:120'],
        ]);

        $tenant = $tenantContext->getTenant();
        $settings = $tenant->settings_json ?? [];
        $settings['white_label'] = [
            'brand_name' => trim($this->brandName),
            'logo_url' => trim($this->logoUrl) ?: null,
            'favicon_url' => trim($this->faviconUrl) ?: null,
            'mail_from_address' => trim($this->mailFromAddress) ?: null,
            'mail_from_name' => trim($this->mailFromName) ?: null,
        ];

        $tenant->forceFill([
            'domain' => trim($this->domain) ?: null,
            'settings_json' => $settings,
        ])->save();

        $this->dispatch('toast', ['title' => 'White-label saved', 'message' => 'Agency branding & SMTP overrides updated.', 'type' => 'success']);
    }

    public function render()
    {
        return view('livewire.modules.white-label-settings')
            ->layoutData(['header' => 'White-Label Branding']);
    }
}
