<?php

namespace App\Jobs\Middleware;

use App\Models\Tenant;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use Closure;

class EnsureModuleIsEnabled
{
    public function __construct(
        private readonly string $moduleKey,
        private readonly ?int $tenantId = null,
    ) {}

    public function handle(object $job, Closure $next): void
    {
        $tenantId = $this->tenantId ?? ($job->tenantId ?? null);
        $tenant = $tenantId ? Tenant::find($tenantId) : null;

        /** @var ModuleManager $moduleManager */
        $moduleManager = app(ModuleManager::class);

        if (! $moduleManager->isEnabled($this->moduleKey, $tenant)) {
            return;
        }

        if ($tenant) {
            app(TenantContext::class)->runFor($tenant, fn () => $next($job));

            return;
        }

        $next($job);
    }
}
