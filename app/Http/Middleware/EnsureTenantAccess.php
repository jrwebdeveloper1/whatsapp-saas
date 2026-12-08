<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\AuditLogger;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantAccess
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->attributes->has('tenant_api_key')) {
            $tenant = $this->tenantContext->getTenant();
            if (! $tenant || $tenant->isSuspended()) {
                abort(403, 'Workspace is suspended or unavailable.');
            }

            return $next($request);
        }

        $user = $request->user();

        if (! $user) {
            abort(401, 'Unauthenticated.');
        }

        $tenant = $this->resolveTenant($request);

        if (! $tenant) {
            if ($user->isSuperAdmin()) {
                $tenant = Tenant::query()->where('status', '!=', 'suspended')->first();
            } else {
                $tenant = $user->tenants()
                    ->orderByDesc('tenant_user.is_default')
                    ->first();
            }
        }

        if (! $tenant) {
            $this->auditLogger->log(
                action: 'security.tenant_missing',
                metadata: ['path' => $request->path()],
                userId: $user->id,
            );

            abort(403, 'No active workspace assigned to your account.');
        }

        if (! $user->belongsToTenant($tenant)) {
            $this->auditLogger->log(
                action: 'security.tenant_access_denied',
                auditable: $tenant,
                metadata: ['path' => $request->path(), 'attempted_tenant_id' => $tenant->id],
                tenantId: $tenant->id,
                userId: $user->id,
            );

            abort(403, 'You do not have access to this workspace.');
        }

        if ($tenant->isSuspended()) {
            $this->auditLogger->log(
                action: 'security.tenant_suspended',
                auditable: $tenant,
                metadata: ['path' => $request->path()],
                tenantId: $tenant->id,
                userId: $user->id,
            );

            abort(403, 'This workspace is currently suspended.');
        }

        $this->tenantContext->setTenant($tenant);

        if ($user->current_tenant_id !== $tenant->id) {
            $user->forceFill(['current_tenant_id' => $tenant->id])->saveQuietly();
        }

        return $next($request);
    }

    private function resolveTenant(Request $request): ?Tenant
    {
        $headerTenant = $request->header('X-Tenant-ID');
        if ($headerTenant !== null && $headerTenant !== '') {
            return Tenant::query()
                ->where('id', $headerTenant)
                ->orWhere('uuid', $headerTenant)
                ->orWhere('slug', $headerTenant)
                ->first();
        }

        $sessionTenantId = $request->hasSession() ? $request->session()->get('current_tenant_id') : null;
        if ($sessionTenantId) {
            return Tenant::find($sessionTenantId);
        }

        if ($request->user()->current_tenant_id) {
            return Tenant::find($request->user()->current_tenant_id);
        }

        return null;
    }
}
