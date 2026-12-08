<?php

namespace Tests\Feature;

use App\Enums\TenantRole;
use App\Jobs\Middleware\EnsureModuleIsEnabled;
use App\Livewire\Settings\TenantModules;
use App\Livewire\SuperAdmin\GlobalModules;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\TestCase;

class ModuleSystemTest extends TestCase
{
    use RefreshDatabase;

    private const EXPECTED_MODULES = [
        'coexistence',
        'templates',
        'contacts',
        'campaigns',
        'chatbot',
        'shared_inbox',
        'flows_commerce',
        'ai_assistant',
        'reports',
        'billing_invoicing',
        'public_api',
        'white_label',
    ];

    public function test_all_twelve_modules_are_registered(): void
    {
        $moduleManager = app(ModuleManager::class);
        $moduleManager->syncSystemModules();

        $keys = $moduleManager->getSystemModules()->pluck('key')->all();

        foreach (self::EXPECTED_MODULES as $expected) {
            $this->assertContains($expected, $keys);
        }

        $this->assertCount(12, $keys);
    }

    public function test_global_kill_switch_overrides_tenant_setting(): void
    {
        $moduleManager = app(ModuleManager::class);
        $moduleManager->syncSystemModules();

        $acme = Tenant::create(['name' => 'Acme', 'slug' => 'acme', 'status' => 'active']);
        $moduleManager->setForTenant('campaigns', $acme, true);
        $this->assertTrue($moduleManager->isEnabled('campaigns', $acme));

        $moduleManager->toggleGlobal('campaigns');

        $this->assertFalse($moduleManager->isGloballyEnabled('campaigns'));
        $this->assertFalse($moduleManager->isEnabled('campaigns', $acme));
    }

    public function test_module_middleware_and_blade_directive_respect_tenant_toggle(): void
    {
        $moduleManager = app(ModuleManager::class);
        $moduleManager->syncSystemModules();

        $acme = Tenant::create(['name' => 'Acme', 'slug' => 'acme', 'status' => 'active']);
        $user = User::factory()->create(['current_tenant_id' => $acme->id]);
        $user->tenants()->attach($acme->id, ['role' => TenantRole::TenantOwner->value, 'is_default' => true]);

        $this->actingAs($user)
            ->get('/m/campaigns')
            ->assertOk();

        $moduleManager->setForTenant('campaigns', $acme, false);

        $this->actingAs($user)
            ->get('/m/campaigns')
            ->assertForbidden();

        app(TenantContext::class)->setTenant($acme);
        $rendered = Blade::render("@module('campaigns')\nCAMPAIGNS_VISIBLE\n@endmodule");
        $this->assertSame('', trim($rendered));

        $moduleManager->setForTenant('campaigns', $acme, true);
        $renderedAfter = Blade::render("@module('campaigns')\nCAMPAIGNS_VISIBLE\n@endmodule");
        $this->assertSame('CAMPAIGNS_VISIBLE', trim($renderedAfter));
    }

    public function test_job_middleware_skips_when_module_disabled(): void
    {
        $moduleManager = app(ModuleManager::class);
        $moduleManager->syncSystemModules();

        $acme = Tenant::create(['name' => 'Acme', 'slug' => 'acme', 'status' => 'active']);
        $moduleManager->setForTenant('campaigns', $acme, false);

        $executed = false;
        $middleware = new EnsureModuleIsEnabled('campaigns', $acme->id);
        $middleware->handle(new \stdClass, function () use (&$executed) {
            $executed = true;
        });

        $this->assertFalse($executed);

        $moduleManager->setForTenant('campaigns', $acme, true);
        $middleware->handle(new \stdClass, function () use (&$executed) {
            $executed = true;
        });

        $this->assertTrue($executed);
    }

    public function test_livewire_tenant_modules_enforces_roles_and_toggles(): void
    {
        $moduleManager = app(ModuleManager::class);
        $moduleManager->syncSystemModules();

        $acme = Tenant::create(['name' => 'Acme', 'slug' => 'acme', 'status' => 'active']);
        $owner = User::factory()->create(['current_tenant_id' => $acme->id]);
        $owner->tenants()->attach($acme->id, ['role' => TenantRole::TenantOwner->value, 'is_default' => true]);

        $agent = User::factory()->create(['current_tenant_id' => $acme->id]);
        $agent->tenants()->attach($acme->id, ['role' => TenantRole::Agent->value, 'is_default' => true]);

        app(TenantContext::class)->setTenant($acme);

        Livewire::actingAs($agent)
            ->test(TenantModules::class)
            ->call('toggleModule', 'campaigns')
            ->assertDispatched('toast');

        $this->assertTrue($moduleManager->isEnabled('campaigns', $acme));

        Livewire::actingAs($owner)
            ->test(TenantModules::class)
            ->call('toggleModule', 'campaigns')
            ->assertDispatched('toast');

        $this->assertFalse($moduleManager->isEnabled('campaigns', $acme));
    }

    public function test_super_admin_global_modules_requires_super_admin(): void
    {
        $moduleManager = app(ModuleManager::class);
        $moduleManager->syncSystemModules();

        $acme = Tenant::create(['name' => 'Acme', 'slug' => 'acme', 'status' => 'active']);
        $owner = User::factory()->create(['current_tenant_id' => $acme->id, 'is_super_admin' => false]);
        $owner->tenants()->attach($acme->id, ['role' => TenantRole::TenantOwner->value, 'is_default' => true]);

        $this->actingAs($owner)
            ->get('/super-admin/modules')
            ->assertForbidden();

        $superAdmin = User::factory()->create(['current_tenant_id' => $acme->id, 'is_super_admin' => true]);
        $superAdmin->tenants()->attach($acme->id, ['role' => TenantRole::SuperAdmin->value, 'is_default' => true]);

        $this->actingAs($superAdmin)
            ->get('/super-admin/modules')
            ->assertOk();

        Livewire::actingAs($superAdmin)
            ->test(GlobalModules::class)
            ->call('toggleGlobal', 'chatbot')
            ->assertDispatched('toast');

        $this->assertFalse($moduleManager->isGloballyEnabled('chatbot'));
    }
}
