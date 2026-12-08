<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isSuperAdmin()) {
            $this->auditLogger->log(
                action: 'security.super_admin_denied',
                metadata: ['path' => $request->path()],
                userId: $user?->id,
            );

            abort(403, 'Super Admin access is required.');
        }

        return $next($request);
    }
}
