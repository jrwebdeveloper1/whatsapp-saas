<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ResolveWhiteLabelTenant
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly ModuleManager $moduleManager,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $tenant = $this->tenantContext->getTenant();

        if (! $tenant && $host !== '' && ! in_array($host, ['localhost', '127.0.0.1'], true)) {
            try {
                $tenant = Tenant::where('domain', $host)
                    ->where('status', '!=', 'suspended')
                    ->first();

                if ($tenant) {
                    $this->tenantContext->setTenant($tenant);
                }
            } catch (Throwable) {
            }
        }

        if ($request->hasSession() && $request->session()->has('current_waba_account_id')) {
            $this->tenantContext->setWabaAccountId((int) $request->session()->get('current_waba_account_id'));
        }

        if ($tenant && $this->moduleManager->isEnabled('white_label', $tenant)) {
            $wl = $tenant->settings_json['white_label'] ?? [];

            View::share('whiteLabel', [
                'brand_name' => $wl['brand_name'] ?? $tenant->name,
                'logo_url' => $wl['logo_url'] ?? null,
                'favicon_url' => $wl['favicon_url'] ?? null,
            ]);

            if (! empty($wl['mail_from_address'])) {
                config([
                    'mail.from.address' => $wl['mail_from_address'],
                    'mail.from.name' => $wl['mail_from_name'] ?? ($wl['brand_name'] ?? $tenant->name),
                ]);
            }
        }

        return $next($request);
    }
}
