<?php

namespace App\Livewire\Settings;

use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Models\WabaAccount;
use App\Services\AuditLogger;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use App\Services\WhatsApp\WabaLifecycleService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('layouts.app')]
#[Title('WhatsApp Connections — PulseWA')]
class WhatsAppConnections extends Component
{
    public string $activeTab = 'direct';

    // Mode A: Direct Cloud API wizard state
    public int $directWizardStep = 1;

    public ?int $editingAccountId = null;

    public string $wabaId = '';

    public string $phoneNumberId = '';

    public string $accessToken = '';

    public ?string $lastTestStatus = null;

    public ?string $lastTestMessage = null;

    public function mount(TenantContext $tenantContext, ModuleManager $moduleManager): void
    {
        $tenant = $tenantContext->getTenant();
        if ($moduleManager->isEnabled('coexistence', $tenant) && ! empty(config('services.meta.app_id'))) {
            $this->activeTab = 'embedded';
        }
    }

    public function saveDirectConnection(TenantContext $tenantContext, AuditLogger $auditLogger): void
    {
        if (! $this->canManage($tenantContext)) {
            $this->denyPermission();

            return;
        }

        $tenant = $tenantContext->getTenant();

        $rules = [
            'wabaId' => ['required', 'string', 'max:64'],
            'phoneNumberId' => ['required', 'string', 'max:64'],
            'accessToken' => [$this->editingAccountId ? 'nullable' : 'required', 'string', 'min:10'],
        ];

        $this->validate($rules);

        $account = $this->editingAccountId
            ? WabaAccount::forTenant($tenant)->findOrFail($this->editingAccountId)
            : new WabaAccount;

        $isNew = ! $account->exists;

        $account->tenant_id = $tenant->id;
        $account->connection_mode = WabaConnectionMode::DirectCloudApi;
        $account->waba_id = trim($this->wabaId);
        $account->phone_number_id = trim($this->phoneNumberId);

        if ($this->accessToken !== '') {
            $account->access_token = trim($this->accessToken);
        }

        if ($isNew || empty($account->webhook_verify_token)) {
            $account->webhook_verify_token = Str::random(40);
        }

        $account->is_active = true;
        $account->save();

        $this->editingAccountId = $account->id;
        $this->accessToken = '';
        $this->directWizardStep = 2;

        $auditLogger->log(
            action: $isNew ? 'waba.direct_created' : 'waba.direct_updated',
            auditable: $account,
            newValues: [
                'waba_id' => $account->waba_id,
                'phone_number_id' => $account->phone_number_id,
                'connection_mode' => $account->connection_mode->value,
            ],
            tenantId: $tenant->id,
            userId: auth()->id(),
        );

        $this->dispatch('toast', [
            'title' => 'Credentials saved',
            'message' => 'Encrypted credentials stored. Configure your Webhook URL & Verify Token next.',
            'type' => 'success',
        ]);
    }

    public function advanceToTestStep(): void
    {
        $this->directWizardStep = 3;
    }

    public function resetDirectWizard(): void
    {
        $this->reset(['editingAccountId', 'wabaId', 'phoneNumberId', 'accessToken', 'lastTestStatus', 'lastTestMessage']);
        $this->directWizardStep = 1;
    }

    public function testConnection(int $accountId, TenantContext $tenantContext, WabaLifecycleService $lifecycle): void
    {
        if (! $this->canManage($tenantContext)) {
            $this->denyPermission();

            return;
        }

        $tenant = $tenantContext->getTenant();
        $account = WabaAccount::forTenant($tenant)->findOrFail($accountId);

        try {
            $profile = $lifecycle->testAndSyncAccount($account, auth()->user());
            $phone = $profile['display_phone_number'] ?? $account->phone_number_id;
            $quality = $profile['quality_rating'] ?? 'UNKNOWN';

            $this->lastTestStatus = 'success';
            $this->lastTestMessage = "Connected to {$phone} (Quality: {$quality}).";

            if ($this->editingAccountId === $account->id) {
                $this->directWizardStep = 3;
            }

            $this->dispatch('toast', [
                'title' => 'Connection verified',
                'message' => $this->lastTestMessage,
                'type' => 'success',
            ]);
        } catch (Throwable $e) {
            $this->lastTestStatus = 'error';
            $this->lastTestMessage = $e->getMessage();

            $this->dispatch('toast', [
                'title' => 'Connection test failed',
                'message' => $e->getMessage(),
                'type' => 'error',
            ]);
        }
    }

    public function completeEmbeddedSignup(
        string $code,
        string $wabaId,
        string $phoneNumberId,
        bool $isCoexistence,
        TenantContext $tenantContext,
        ModuleManager $moduleManager,
        WabaLifecycleService $lifecycle,
    ): void {
        if (! $this->canManage($tenantContext)) {
            $this->denyPermission();

            return;
        }

        $tenant = $tenantContext->getTenant();

        if (! $moduleManager->isEnabled('coexistence', $tenant)) {
            $this->dispatch('toast', [
                'title' => 'Module disabled',
                'message' => 'Enable the WhatsApp Coexistence module to use Tech Provider Embedded Signup.',
                'type' => 'warning',
            ]);

            return;
        }

        try {
            $account = $lifecycle->completeEmbeddedSignup(
                tenant: $tenant,
                code: $code,
                wabaId: $wabaId,
                phoneNumberId: $phoneNumberId,
                isCoexistence: $isCoexistence,
                actor: auth()->user(),
            );

            $this->dispatch('toast', [
                'title' => $isCoexistence ? 'Coexistence connected' : 'Cloud API connected',
                'message' => $isCoexistence
                    ? "WABA {$account->waba_id} subscribed & history sync triggered."
                    : "WABA {$account->waba_id} subscribed to webhooks.",
                'type' => 'success',
            ]);
        } catch (Throwable $e) {
            $this->dispatch('toast', [
                'title' => 'Embedded Signup failed',
                'message' => $e->getMessage(),
                'type' => 'error',
            ]);
        }
    }

    public function graduateAccount(int $accountId, TenantContext $tenantContext, WabaLifecycleService $lifecycle): void
    {
        if (! $this->canManage($tenantContext)) {
            $this->denyPermission();

            return;
        }

        $tenant = $tenantContext->getTenant();
        $account = WabaAccount::forTenant($tenant)->findOrFail($accountId);

        try {
            $lifecycle->graduateToCloudApi($account, auth()->user());

            $this->dispatch('toast', [
                'title' => 'Graduated to Full Cloud API',
                'message' => 'Connection switched to Cloud API while preserving all synced contacts, templates, and chat history.',
                'type' => 'success',
            ]);
        } catch (Throwable $e) {
            $this->dispatch('toast', [
                'title' => 'Graduation failed',
                'message' => $e->getMessage(),
                'type' => 'error',
            ]);
        }
    }

    public function toggleActive(int $accountId, TenantContext $tenantContext, AuditLogger $auditLogger): void
    {
        if (! $this->canManage($tenantContext)) {
            $this->denyPermission();

            return;
        }

        $tenant = $tenantContext->getTenant();
        $account = WabaAccount::forTenant($tenant)->findOrFail($accountId);
        $old = $account->is_active;
        $account->forceFill(['is_active' => ! $old])->save();

        $auditLogger->log(
            action: 'waba.status_toggled',
            auditable: $account,
            oldValues: ['is_active' => $old],
            newValues: ['is_active' => $account->is_active],
            tenantId: $tenant->id,
            userId: auth()->id(),
        );
    }

    public function render(TenantContext $tenantContext, ModuleManager $moduleManager)
    {
        $tenant = $tenantContext->getTenant();
        $canManage = $this->canManage($tenantContext);
        $coexistenceEnabled = $moduleManager->isEnabled('coexistence', $tenant);

        $accounts = $tenant
            ? WabaAccount::forTenant($tenant)->latest('id')->get()
            : collect();

        $wizardAccount = $this->editingAccountId && $tenant
            ? WabaAccount::forTenant($tenant)->find($this->editingAccountId)
            : null;

        return view('livewire.settings.whats-app-connections', [
            'tenant' => $tenant,
            'accounts' => $accounts,
            'canManage' => $canManage,
            'coexistenceEnabled' => $coexistenceEnabled,
            'wizardAccount' => $wizardAccount,
            'metaAppId' => config('services.meta.app_id'),
            'metaConfigId' => config('services.meta.config_id'),
            'metaGraphVersion' => config('services.meta.graph_version', 'v21.0'),
        ])->layoutData(['header' => 'Settings · WhatsApp Connections']);
    }

    private function canManage(TenantContext $tenantContext): bool
    {
        $tenant = $tenantContext->getTenant();
        $user = auth()->user();

        return (bool) ($tenant && $user?->hasTenantRole(
            $tenant,
            TenantRole::SuperAdmin,
            TenantRole::TenantOwner,
            TenantRole::Admin,
        ));
    }

    private function denyPermission(): void
    {
        $this->dispatch('toast', [
            'title' => 'Permission denied',
            'message' => 'Only Workspace Owners or Admins can manage WhatsApp connections.',
            'type' => 'error',
        ]);
    }
}
