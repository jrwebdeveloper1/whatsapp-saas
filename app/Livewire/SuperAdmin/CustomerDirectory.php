<?php

namespace App\Livewire\SuperAdmin;

use App\Enums\TenantRole;
use App\Models\Plan;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\TenantWelcomeNotification;
use App\Services\AuditLogger;
use App\Services\Billing\PlanQuotaService;
use App\Services\Billing\WalletService;
use App\Services\ModuleManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Customers — Super Admin')]
class CustomerDirectory extends Component
{
    public string $search = '';

    public string $statusFilter = 'all';

    public string $planFilter = 'all';

    // Create Customer slide-over
    public bool $showCreateModal = false;

    public string $businessName = '';

    public string $ownerName = '';

    public string $ownerEmail = '';

    public string $ownerPhone = '';

    public string $planId = '';

    /**
     * @var array<string, bool>
     */
    public array $moduleOverrides = [];

    public int $initialWalletDollars = 0;

    // Adjust Wallet modal
    public bool $showWalletModal = false;

    public ?int $adjustTenantId = null;

    public string $adjustType = 'credit';

    public int $adjustAmountDollars = 10;

    public string $adjustReason = '';

    public function mount(): void
    {
        $this->resetModuleOverrides();
    }

    public function openCreateModal(): void
    {
        $this->reset(['businessName', 'ownerName', 'ownerEmail', 'ownerPhone', 'planId', 'initialWalletDollars']);
        $this->resetModuleOverrides();
        $this->showCreateModal = true;
    }

    public function updatedPlanId(string $value): void
    {
        if ($value === '') {
            $this->resetModuleOverrides();

            return;
        }

        $plan = Plan::find((int) $value);
        if (! $plan || empty($plan->included_modules_json)) {
            return;
        }

        foreach (array_keys(config('modules', [])) as $key) {
            $this->moduleOverrides[$key] = in_array($key, $plan->included_modules_json, true);
        }
    }

    public function createCustomer(
        ModuleManager $moduleManager,
        PlanQuotaService $quotaService,
        WalletService $walletService,
        AuditLogger $auditLogger,
    ): void {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403);
        }

        $this->validate([
            'businessName' => ['required', 'string', 'max:120'],
            'ownerName' => ['required', 'string', 'max:120'],
            'ownerEmail' => ['required', 'email', 'max:255'],
            'ownerPhone' => ['nullable', 'string', 'max:32'],
            'planId' => ['nullable', 'integer', 'exists:plans,id'],
            'initialWalletDollars' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $moduleManager->syncSystemModules();

        [$tenant, $owner] = DB::transaction(function () use ($moduleManager, $quotaService, $walletService, $auditLogger) {
            $baseSlug = Str::slug($this->businessName) ?: 'workspace';
            $slug = Tenant::where('slug', $baseSlug)->exists()
                ? "{$baseSlug}-" . Str::lower(Str::random(4))
                : $baseSlug;

            $tenant = Tenant::create([
                'name' => trim($this->businessName),
                'slug' => $slug,
                'status' => 'active',
                'settings_json' => array_filter([
                    'owner_phone' => trim($this->ownerPhone) ?: null,
                ]),
            ]);

            $owner = User::where('email', strtolower(trim($this->ownerEmail)))->first();
            if (! $owner) {
                $owner = User::create([
                    'name' => trim($this->ownerName),
                    'email' => strtolower(trim($this->ownerEmail)),
                    'password' => Hash::make(Str::random(32)),
                    'current_tenant_id' => $tenant->id,
                ]);
            } elseif (! $owner->current_tenant_id) {
                $owner->forceFill(['current_tenant_id' => $tenant->id])->saveQuietly();
            }

            $tenant->users()->syncWithoutDetaching([
                $owner->id => [
                    'role' => TenantRole::TenantOwner->value,
                    'is_default' => true,
                    'joined_at' => now(),
                ],
            ]);

            if ($this->planId !== '') {
                $plan = Plan::findOrFail((int) $this->planId);
                $quotaService->assignPlan($tenant, $plan);
            }

            foreach ($this->moduleOverrides as $moduleKey => $enabled) {
                if (array_key_exists($moduleKey, config('modules', []))) {
                    $moduleManager->setForTenant($moduleKey, $tenant, (bool) $enabled);
                }
            }

            $billingEnabled = $moduleManager->isGloballyEnabled('billing_invoicing')
                && (bool) ($this->moduleOverrides['billing_invoicing'] ?? false);

            if ($billingEnabled && $this->initialWalletDollars > 0) {
                $cents = $this->initialWalletDollars * 100;
                $walletService->credit($tenant, $cents);

                WalletTransaction::withoutGlobalScope(TenantScope::class)->create([
                    'tenant_id' => $tenant->id,
                    'type' => 'topup',
                    'gateway' => 'manual',
                    'amount_cents' => $cents,
                    'currency' => 'USD',
                    'description' => 'Initial wallet credit on provisioning',
                ]);
            }

            $auditLogger->log(
                action: 'tenant.provisioned',
                auditable: $tenant,
                newValues: [
                    'name' => $tenant->name,
                    'owner_email' => $owner->email,
                    'plan_id' => $this->planId !== '' ? (int) $this->planId : null,
                    'initial_wallet_cents' => $billingEnabled ? ($this->initialWalletDollars * 100) : 0,
                ],
                tenantId: $tenant->id,
                userId: auth()->id(),
            );

            return [$tenant, $owner];
        });

        $owner->notify(new TenantWelcomeNotification($tenant, TenantRole::TenantOwner->value));

        $this->showCreateModal = false;
        $this->dispatch('toast', [
            'title' => 'Customer provisioned',
            'message' => "{$tenant->name} created and welcome email queued for {$owner->email}.",
            'type' => 'success',
        ]);
    }

    public function suspendTenant(int $tenantId, AuditLogger $auditLogger): void
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403);
        }

        $tenant = Tenant::findOrFail($tenantId);
        $old = $tenant->status;
        $tenant->forceFill(['status' => 'suspended'])->save();

        $auditLogger->log(
            action: 'tenant.suspended',
            auditable: $tenant,
            oldValues: ['status' => $old],
            newValues: ['status' => 'suspended'],
            tenantId: $tenant->id,
            userId: auth()->id(),
        );

        $this->dispatch('toast', [
            'title' => 'Tenant suspended',
            'message' => "{$tenant->name} is now blocked from login, APIs, and campaigns.",
            'type' => 'warning',
        ]);
    }

    public function reactivateTenant(int $tenantId, AuditLogger $auditLogger): void
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403);
        }

        $tenant = Tenant::findOrFail($tenantId);
        $old = $tenant->status;
        $tenant->forceFill(['status' => 'active'])->save();

        $auditLogger->log(
            action: 'tenant.reactivated',
            auditable: $tenant,
            oldValues: ['status' => $old],
            newValues: ['status' => 'active'],
            tenantId: $tenant->id,
            userId: auth()->id(),
        );

        $this->dispatch('toast', [
            'title' => 'Tenant reactivated',
            'message' => "{$tenant->name} access has been restored.",
            'type' => 'success',
        ]);
    }

    public function openWalletModal(int $tenantId): void
    {
        $this->adjustTenantId = $tenantId;
        $this->adjustType = 'credit';
        $this->adjustAmountDollars = 10;
        $this->adjustReason = '';
        $this->showWalletModal = true;
    }

    public function submitWalletAdjustment(WalletService $walletService, AuditLogger $auditLogger): void
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403);
        }

        $this->validate([
            'adjustTenantId' => ['required', 'integer', 'exists:tenants,id'],
            'adjustType' => ['required', 'in:credit,debit'],
            'adjustAmountDollars' => ['required', 'integer', 'min:1', 'max:100000'],
            'adjustReason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $tenant = Tenant::findOrFail($this->adjustTenantId);
        $cents = $this->adjustAmountDollars * 100;
        $current = $walletService->getBalance($tenant);

        if ($this->adjustType === 'credit') {
            $newBalance = $walletService->credit($tenant, $cents);
            $signed = $cents;
        } else {
            $newBalance = max(0, $current - $cents);
            $walletService->seedBalance($tenant, $newBalance);
            $signed = -$cents;
        }

        WalletTransaction::withoutGlobalScope(TenantScope::class)->create([
            'tenant_id' => $tenant->id,
            'type' => $this->adjustType === 'credit' ? 'topup' : 'debit',
            'gateway' => 'manual',
            'amount_cents' => $signed,
            'currency' => 'USD',
            'description' => trim($this->adjustReason),
        ]);

        $auditLogger->log(
            action: 'wallet.manual_adjustment',
            auditable: $tenant,
            oldValues: ['balance_cents' => $current],
            newValues: ['balance_cents' => $newBalance, 'delta_cents' => $signed],
            metadata: ['reason' => trim($this->adjustReason)],
            tenantId: $tenant->id,
            userId: auth()->id(),
        );

        $this->showWalletModal = false;
        $this->dispatch('toast', [
            'title' => 'Wallet adjusted',
            'message' => "{$tenant->name} balance updated to $" . number_format($newBalance / 100, 2) . '.',
            'type' => 'success',
        ]);
    }

    public function startImpersonation(int $tenantId, AuditLogger $auditLogger): void
    {
        $user = auth()->user();
        if (! $user?->isSuperAdmin()) {
            abort(403);
        }

        $tenant = Tenant::findOrFail($tenantId);

        if (! session()->has('impersonator_id')) {
            session()->put('impersonator_id', $user->id);
        }
        session()->put('impersonated_tenant_id', $tenant->id);
        session()->put('current_tenant_id', $tenant->id);

        $user->forceFill(['current_tenant_id' => $tenant->id])->saveQuietly();

        $auditLogger->log(
            action: 'support.impersonation_started',
            auditable: $tenant,
            tenantId: $tenant->id,
            userId: $user->id,
        );

        $this->redirect(route('dashboard'), navigate: true);
    }

    public function render(ModuleManager $moduleManager, WalletService $walletService)
    {
        $tenants = Tenant::query()
            ->with(['users' => fn ($q) => $q->wherePivot('role', TenantRole::TenantOwner->value), 'subscription.plan'])
            ->withCount('wabaAccounts')
            ->when($this->search !== '', function ($q) {
                $term = '%' . $this->search . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('name', 'like', $term)
                        ->orWhere('slug', 'like', $term)
                        ->orWhereHas('users', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term));
                });
            })
            ->when($this->statusFilter !== 'all', fn ($q) => $q->where('status', $this->statusFilter))
            ->when($this->planFilter !== 'all', fn ($q) => $q->whereHas('subscription', fn ($s) => $s->where('plan_id', (int) $this->planFilter)))
            ->latest('id')
            ->get()
            ->map(function (Tenant $t) use ($walletService) {
                $t->setAttribute('wallet_balance_cents', $walletService->getBalance($t));

                return $t;
            });

        return view('livewire.super-admin.customer-directory', [
            'tenants' => $tenants,
            'plans' => Plan::where('is_active', true)->orderBy('price_monthly_cents')->get(),
            'moduleDefinitions' => config('modules', []),
            'billingGloballyEnabled' => $moduleManager->isGloballyEnabled('billing_invoicing'),
        ])->layoutData(['header' => 'Super Admin · Customers']);
    }

    private function resetModuleOverrides(): void
    {
        $overrides = [];
        foreach (config('modules', []) as $key => $meta) {
            $overrides[$key] = (bool) ($meta['default_enabled'] ?? true);
        }
        $this->moduleOverrides = $overrides;
    }
}
