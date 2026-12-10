<?php

namespace App\Http\Middleware;

use App\Models\Scopes\TenantScope;
use App\Models\TenantApiKey;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateTenantApiKey
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function handle(Request $request, Closure $next, ?string $requiredScope = null): Response
    {
        if ($existingKey = $request->attributes->get('tenant_api_key')) {
            if ($requiredScope !== null && ! $existingKey->hasScope($requiredScope)) {
                return response()->json(['message' => "Missing required API key scope [{$requiredScope}]."], 403);
            }

            return $next($request);
        }

        $rawKey = $this->extractApiKey($request);

        if ($rawKey !== null) {
            $hash = hash('sha256', $rawKey);
            $apiKey = TenantApiKey::withoutGlobalScope(TenantScope::class)
                ->with('tenant')
                ->where('token_hash', $hash)
                ->where('is_active', true)
                ->first();

            if (! $apiKey || ! $apiKey->tenant || ($apiKey->expires_at && $apiKey->expires_at->isPast())) {
                return response()->json(['message' => 'Invalid or expired API key.'], 401);
            }

            if ($apiKey->tenant->isSuspended()) {
                return response()->json(['message' => 'Workspace is suspended.'], 403);
            }

            if ($requiredScope !== null && ! $apiKey->hasScope($requiredScope)) {
                return response()->json(['message' => "Missing required API key scope [{$requiredScope}]."], 403);
            }

            $rateKey = "api_key:{$apiKey->id}";
            if (RateLimiter::tooManyAttempts($rateKey, $apiKey->rate_limit_per_minute)) {
                return response()->json([
                    'message' => 'API key rate limit exceeded.',
                    'retry_after' => RateLimiter::availableIn($rateKey),
                ], 429);
            }
            RateLimiter::hit($rateKey, 60);

            $apiKey->forceFill(['last_used_at' => now()])->saveQuietly();
            $this->tenantContext->setTenant($apiKey->tenant);
            $request->attributes->set('tenant_api_key', $apiKey);

            return $next($request);
        }

        // Fallback to Sanctum bearer user token if no sk_live_ key was provided
        if (Auth::guard('sanctum')->check()) {
            Auth::shouldUse('sanctum');

            return $next($request);
        }

        return response()->json(['message' => 'Unauthenticated.'], 401);
    }

    private function extractApiKey(Request $request): ?string
    {
        $bearer = $request->bearerToken();
        if (is_string($bearer) && str_starts_with($bearer, 'sk_live_')) {
            return $bearer;
        }

        $header = $request->header('X-Api-Key');
        if (is_string($header) && str_starts_with($header, 'sk_live_')) {
            return $header;
        }

        return null;
    }
}
