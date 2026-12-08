<?php

namespace App\Livewire;

use App\Models\AuditLog;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Overview — PulseWA')]
class Dashboard extends Component
{
    public function render(TenantContext $tenantContext, ModuleManager $moduleManager)
    {
        $tenant = $tenantContext->getTenant();
        $modules = $moduleManager->getModulesForTenant($tenant);

        $recentLogs = AuditLog::query()
            ->with('user')
            ->when($tenant, fn ($q) => $q->where('tenant_id', $tenant->id))
            ->latest('created_at')
            ->limit(6)
            ->get();

        return view('livewire.dashboard', [
            'tenant' => $tenant,
            'modules' => $modules,
            'enabledCount' => $modules->where('effective_enabled', true)->count(),
            'totalCount' => $modules->count(),
            'recentLogs' => $recentLogs,
        ])->layoutData(['header' => 'Overview']);
    }
}
