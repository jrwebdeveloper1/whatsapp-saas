<?php

namespace App\Services;

use App\Models\Scopes\TenantScope;
use App\Models\SystemModule;
use App\Models\Tenant;
use App\Models\TenantModule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class ModuleManager
{
    private const GLOBAL_CACHE_KEY = 'modules:global:map';

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function syncSystemModules(): void
    {
        $definitions = config('modules', []);

        foreach ($definitions as $key => $meta) {
            SystemModule::updateOrCreate(
                ['module_key' => $key],
                [
                    'name' => $meta['name'],
                    'description' => $meta['description'] ?? null,
                    'category' => $meta['category'] ?? 'core',
                    'default_for_tenants' => (bool) ($meta['default_enabled'] ?? true),
                    'sort_order' => (int) ($meta['sort_order'] ?? 0),
                ]
            );
        }

        $this->forgetGlobalCache();
    }

    public function isGloballyEnabled(string $moduleKey): bool
    {
        $globalMap = $this->getGlobalModuleMap();

        if (! array_key_exists($moduleKey, $globalMap)) {
            return (bool) config("modules.{$moduleKey}.default_enabled", false);
        }

        return (bool) $globalMap[$moduleKey]['is_globally_enabled'];
    }

    public function isEnabled(string $moduleKey, Tenant|int|null $tenant = null): bool
    {
        if (! $this->isGloballyEnabled($moduleKey)) {
            return false;
        }

        $tenantId = match (true) {
            $tenant instanceof Tenant => $tenant->id,
            is_int($tenant) => $tenant,
            default => $this->tenantContext->id(),
        };

        if ($tenantId === null) {
            return $this->getDefaultForTenants($moduleKey);
        }

        $tenantMap = $this->getTenantModuleMap($tenantId);

        if (array_key_exists($moduleKey, $tenantMap)) {
            return (bool) $tenantMap[$moduleKey];
        }

        return $this->getDefaultForTenants($moduleKey);
    }

    public function toggleGlobal(string $moduleKey): bool
    {
        $this->assertValidModule($moduleKey);

        $module = SystemModule::query()->where('module_key', $moduleKey)->first();

        if (! $module) {
            $this->syncSystemModules();
            $module = SystemModule::query()->where('module_key', $moduleKey)->firstOrFail();
        }

        $old = $module->is_globally_enabled;
        $module->is_globally_enabled = ! $old;
        $module->save();

        $this->forgetGlobalCache();

        $this->auditLogger->log(
            action: 'system_module.toggled',
            auditable: $module,
            oldValues: ['is_globally_enabled' => $old],
            newValues: ['is_globally_enabled' => $module->is_globally_enabled],
            metadata: ['module_key' => $moduleKey],
        );

        return $module->is_globally_enabled;
    }

    public function setForTenant(string $moduleKey, Tenant $tenant, bool $enabled, array $settings = []): TenantModule
    {
        $this->assertValidModule($moduleKey);

        $existing = TenantModule::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('module_key', $moduleKey)
            ->first();

        $old = $existing?->is_enabled ?? $this->getDefaultForTenants($moduleKey);

        $record = TenantModule::withoutGlobalScope(TenantScope::class)->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'module_key' => $moduleKey,
            ],
            [
                'is_enabled' => $enabled,
                'settings_json' => $settings !== [] ? $settings : ($existing?->settings_json ?? null),
            ]
        );

        $this->forgetTenantCache($tenant->id);

        $this->auditLogger->log(
            action: 'tenant_module.toggled',
            auditable: $record,
            oldValues: ['is_enabled' => $old],
            newValues: ['is_enabled' => $enabled],
            metadata: ['module_key' => $moduleKey],
            tenantId: $tenant->id,
        );

        return $record;
    }

    public function toggleForTenant(string $moduleKey, Tenant $tenant): bool
    {
        $current = $this->isEnabled($moduleKey, $tenant);

        if (! $this->isGloballyEnabled($moduleKey)) {
            return false;
        }

        $record = $this->setForTenant($moduleKey, $tenant, ! $current);

        return $record->is_enabled;
    }

    public function getSystemModules(): Collection
    {
        $modules = SystemModule::query()->orderBy('sort_order')->get();

        if ($modules->isEmpty() && config('modules', []) !== []) {
            $this->syncSystemModules();
            $modules = SystemModule::query()->orderBy('sort_order')->get();
        }

        return $modules->map(function (SystemModule $module): array {
            $configMeta = config("modules.{$module->module_key}", []);

            return [
                'key' => $module->module_key,
                'name' => $module->name,
                'description' => $module->description,
                'category' => $module->category,
                'route' => $configMeta['route'] ?? null,
                'is_globally_enabled' => $module->is_globally_enabled,
                'default_for_tenants' => $module->default_for_tenants,
                'sort_order' => $module->sort_order,
            ];
        });
    }

    public function getModulesForTenant(?Tenant $tenant = null): Collection
    {
        $tenantId = $tenant?->id ?? $this->tenantContext->id();
        $tenantMap = $tenantId ? $this->getTenantModuleMap($tenantId) : [];

        return $this->getSystemModules()->map(function (array $module) use ($tenantMap): array {
            $key = $module['key'];
            $tenantEnabled = array_key_exists($key, $tenantMap)
                ? (bool) $tenantMap[$key]
                : (bool) $module['default_for_tenants'];

            return [
                ...$module,
                'tenant_enabled' => $tenantEnabled,
                'effective_enabled' => $module['is_globally_enabled'] && $tenantEnabled,
            ];
        });
    }

    public function forgetGlobalCache(): void
    {
        Cache::forget(self::GLOBAL_CACHE_KEY);
    }

    public function forgetTenantCache(int $tenantId): void
    {
        Cache::forget($this->tenantCacheKey($tenantId));
    }

    private function getGlobalModuleMap(): array
    {
        return Cache::remember(self::GLOBAL_CACHE_KEY, now()->addMinutes(10), function (): array {
            $rows = SystemModule::query()->get();

            if ($rows->isEmpty() && config('modules', []) !== []) {
                $this->syncSystemModules();
                $rows = SystemModule::query()->get();
            }

            $map = [];
            foreach ($rows as $row) {
                $map[$row->module_key] = [
                    'is_globally_enabled' => (bool) $row->is_globally_enabled,
                    'default_for_tenants' => (bool) $row->default_for_tenants,
                ];
            }

            return $map;
        });
    }

    private function getTenantModuleMap(int $tenantId): array
    {
        return Cache::remember($this->tenantCacheKey($tenantId), now()->addMinutes(10), function () use ($tenantId): array {
            return TenantModule::withoutGlobalScope(TenantScope::class)
                ->where('tenant_id', $tenantId)
                ->pluck('is_enabled', 'module_key')
                ->map(fn ($v) => (bool) $v)
                ->all();
        });
    }

    private function getDefaultForTenants(string $moduleKey): bool
    {
        $globalMap = $this->getGlobalModuleMap();

        if (array_key_exists($moduleKey, $globalMap)) {
            return (bool) $globalMap[$moduleKey]['default_for_tenants'];
        }

        return (bool) config("modules.{$moduleKey}.default_enabled", false);
    }

    private function tenantCacheKey(int $tenantId): string
    {
        return "modules:tenant:{$tenantId}:map";
    }

    private function assertValidModule(string $moduleKey): void
    {
        if (! array_key_exists($moduleKey, config('modules', []))) {
            throw new InvalidArgumentException("Unknown module key [{$moduleKey}].");
        }
    }
}
