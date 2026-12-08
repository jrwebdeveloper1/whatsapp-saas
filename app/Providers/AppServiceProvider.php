<?php

namespace App\Providers;

use App\Contracts\WhatsAppClientInterface;
use App\Models\User;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use App\Services\WhatsApp\FakeMetaDriver;
use App\Services\WhatsApp\MetaCloudDriver;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
        $driver = env('WHATSAPP_DRIVER', 'meta') === 'fake'
            ? FakeMetaDriver::class
            : MetaCloudDriver::class;
        $this->app->bind(WhatsAppClientInterface::class, $driver);
    }

    public function boot(): void
    {
        Blade::if('module', function (string $moduleKey): bool {
            return app(ModuleManager::class)->isEnabled($moduleKey);
        });

        Gate::define('viewPulse', function (User $user): bool {
            return $user->isSuperAdmin();
        });
    }
}
