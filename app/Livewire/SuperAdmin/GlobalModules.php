<?php

namespace App\Livewire\SuperAdmin;

use App\Models\AuditLog;
use App\Models\Tenant;
use App\Services\ModuleManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Super Admin · Global Modules — PulseWA')]
class GlobalModules extends Component
{
    public string $search = '';

    public ?int $selectedTenantId = null;

    public function mount(): void
    {
        $this->selectedTenantId = Tenant::query()->value('id');
    }

    public function toggleGlobal(string $moduleKey, ModuleManager $moduleManager): void
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403);
        }

        $enabled = $moduleManager->toggleGlobal($moduleKey);
        $name = config("modules.{$moduleKey}.name", $moduleKey);

        $this->dispatch('toast', [
            'title' => $enabled ? "{$name} globally enabled" : "{$name} globally disabled",
            'message' => $enabled
                ? 'Tenants can now enable and use this module.'
                : 'Blocked across all tenants immediately.',
            'type' => $enabled ? 'success' : 'warning',
        ]);
    }

    public function toggleForSelectedTenant(string $moduleKey, ModuleManager $moduleManager): void
    {
        if (! auth()->user()?->isSuperAdmin() || ! $this->selectedTenantId) {
            abort(403);
        }

        $tenant = Tenant::findOrFail($this->selectedTenantId);
        $enabled = $moduleManager->toggleForTenant($moduleKey, $tenant);
        $name = config("modules.{$moduleKey}.name", $moduleKey);

        $this->dispatch('toast', [
            'title' => "{$name} " . ($enabled ? 'enabled' : 'disabled'),
            'message' => "Override saved for {$tenant->name}.",
            'type' => 'success',
        ]);
    }

    public function render(ModuleManager $moduleManager)
    {
        $systemModules = $moduleManager->getSystemModules()
            ->when($this->search !== '', function ($collection) {
                $q = strtolower($this->search);

                return $collection->filter(fn ($m) => str_contains(strtolower($m['name']), $q) || str_contains(strtolower($m['key']), $q));
            });

        $tenants = Tenant::query()->orderBy('name')->get();
        $selectedTenant = $this->selectedTenantId ? $tenants->firstWhere('id', $this->selectedTenantId) : null;
        $tenantModules = $selectedTenant ? $moduleManager->getModulesForTenant($selectedTenant) : collect();

        $recentLogs = AuditLog::query()
            ->with(['user', 'tenant'])
            ->latest('created_at')
            ->limit(10)
            ->get();

        return view('livewire.super-admin.global-modules', [
            'systemModules' => $systemModules,
            'tenants' => $tenants,
            'selectedTenant' => $selectedTenant,
            'tenantModules' => $tenantModules,
            'recentLogs' => $recentLogs,
        ])->layoutData(['header' => 'Super Admin · Global Modules']);
    }
}
