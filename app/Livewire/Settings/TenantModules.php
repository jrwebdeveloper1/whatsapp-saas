<?php

namespace App\Livewire\Settings;

use App\Enums\TenantRole;
use App\Models\AuditLog;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Tenant Modules — PulseWA')]
class TenantModules extends Component
{
    public string $search = '';

    public string $category = 'all';

    public function toggleModule(string $moduleKey, TenantContext $tenantContext, ModuleManager $moduleManager): void
    {
        $tenant = $tenantContext->getTenant();
        $user = auth()->user();

        if (! $tenant || ! $user?->hasTenantRole($tenant, TenantRole::SuperAdmin, TenantRole::TenantOwner, TenantRole::Admin)) {
            $this->dispatch('toast', [
                'title' => 'Permission denied',
                'message' => 'Only Owners or Admins can toggle workspace modules.',
                'type' => 'error',
            ]);

            return;
        }

        if (! $moduleManager->isGloballyEnabled($moduleKey)) {
            $this->dispatch('toast', [
                'title' => 'Globally disabled',
                'message' => 'This module is disabled at the platform level by a Super Admin.',
                'type' => 'warning',
            ]);

            return;
        }

        $enabled = $moduleManager->toggleForTenant($moduleKey, $tenant);
        $name = config("modules.{$moduleKey}.name", $moduleKey);

        $this->dispatch('toast', [
            'title' => $enabled ? "{$name} enabled" : "{$name} disabled",
            'message' => "Updated for {$tenant->name}.",
            'type' => 'success',
        ]);
    }

    public function render(TenantContext $tenantContext, ModuleManager $moduleManager)
    {
        $tenant = $tenantContext->getTenant();
        $user = auth()->user();
        $canManage = $tenant && $user?->hasTenantRole($tenant, TenantRole::SuperAdmin, TenantRole::TenantOwner, TenantRole::Admin);

        $modules = $moduleManager->getModulesForTenant($tenant)
            ->when($this->search !== '', function ($collection) {
                $q = strtolower($this->search);

                return $collection->filter(fn ($m) => str_contains(strtolower($m['name']), $q) || str_contains(strtolower($m['description'] ?? ''), $q));
            })
            ->when($this->category !== 'all', fn ($c) => $c->where('category', $this->category));

        $categories = $moduleManager->getModulesForTenant($tenant)->pluck('category')->unique()->values();

        $auditLogs = AuditLog::query()
            ->with('user')
            ->where('tenant_id', $tenant?->id)
            ->where('action', 'like', '%module%')
            ->latest('created_at')
            ->limit(8)
            ->get();

        return view('livewire.settings.tenant-modules', [
            'tenant' => $tenant,
            'modules' => $modules,
            'categories' => $categories,
            'canManage' => $canManage,
            'auditLogs' => $auditLogs,
        ])->layoutData(['header' => 'Settings · Modules']);
    }
}
