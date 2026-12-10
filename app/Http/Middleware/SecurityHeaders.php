<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if (!$response->headers->has('Content-Security-Policy')) {
            $viteOrigins = app()->isLocal()
                ? ' http://localhost:5173 http://127.0.0.1:5173 http://[::1]:5173 http://192.168.1.2:5173'
                : '';

            $csp = implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval'{$viteOrigins}",
                "style-src 'self' 'unsafe-inline' https://fonts.bunny.net{$viteOrigins}",
                "font-src 'self' data: https://fonts.bunny.net",
                "img-src 'self' data: blob: https:",
                "connect-src 'self' ws: wss:{$viteOrigins}",
                "frame-ancestors 'self'",
                "base-uri 'self'",
                "form-action 'self'",
            ]);

            $response->headers->set('Content-Security-Policy', $csp);
        }

        return $response;
    }
}
