<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use App\Services\ModuleManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckModuleEnabled
{
    public function __construct(
        private readonly ModuleManager $moduleManager,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function handle(Request $request, Closure $next, string $moduleKey): Response
    {
        if (! $this->moduleManager->isEnabled($moduleKey)) {
            $this->auditLogger->log(
                action: 'module.access_blocked',
                metadata: [
                    'module_key' => $moduleKey,
                    'path' => $request->path(),
                ],
            );

            abort(403, "The [{$moduleKey}] module is currently disabled.");
        }

        return $next($request);
    }
}
