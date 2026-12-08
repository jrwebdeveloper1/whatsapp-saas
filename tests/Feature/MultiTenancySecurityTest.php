<?php

namespace Tests\Feature;

use App\Enums\TenantRole;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\User;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class MultiTenancySecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_belongs_to_tenant_isolates_queries_and_auto_assigns_tenant_id(): void
    {
        $acme = Tenant::create(['name' => 'Acme', 'slug' => 'acme', 'status' => 'active']);
        $nova = Tenant::create(['name' => 'Nova', 'slug' => 'nova', 'status' => 'active']);

        $context = app(TenantContext::class);

        $context->runFor($acme, function () {
            $record = TenantModule::create(['module_key' => 'campaigns', 'is_enabled' => true]);
            $this->assertSame(1, TenantModule::count());
            $this->assertNotNull($record->tenant_id);
        });

        $context->runFor($nova, function () {
            $this->assertSame(0, TenantModule::count());
            TenantModule::create(['module_key' => 'campaigns', 'is_enabled' => false]);
            $this->assertSame(1, TenantModule::count());
        });

        $this->assertSame(2, TenantModule::withoutGlobalScopes()->count());
    }

    public function test_belongs_to_tenant_throws_when_creating_without_tenant_context(): void
    {
        app(TenantContext::class)->clear();

        $this->expectException(RuntimeException::class);
        TenantModule::create(['module_key' => 'campaigns', 'is_enabled' => true]);
    }

    public function test_ensure_tenant_access_blocks_unauthorized_tenant_and_logs_audit(): void
    {
        app(ModuleManager::class)->syncSystemModules();

        $acme = Tenant::create(['name' => 'Acme', 'slug' => 'acme', 'status' => 'active']);
        $nova = Tenant::create(['name' => 'Nova', 'slug' => 'nova', 'status' => 'active']);

        $user = User::factory()->create(['current_tenant_id' => $acme->id]);
        $user->tenants()->attach($acme->id, ['role' => TenantRole::TenantOwner->value, 'is_default' => true]);

        $response = $this->actingAs($user)
            ->withHeader('X-Tenant-ID', $nova->slug)
            ->get('/dashboard');

        $response->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'security.tenant_access_denied',
            'user_id' => $user->id,
            'tenant_id' => $nova->id,
        ]);
    }

    public function test_suspended_tenant_is_blocked(): void
    {
        $tenant = Tenant::create(['name' => 'Suspended Co', 'slug' => 'suspended-co', 'status' => 'suspended']);
        $user = User::factory()->create(['current_tenant_id' => $tenant->id]);
        $user->tenants()->attach($tenant->id, ['role' => TenantRole::TenantOwner->value, 'is_default' => true]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertForbidden();

        $this->assertTrue(
            AuditLog::where('action', 'security.tenant_suspended')->where('tenant_id', $tenant->id)->exists()
        );
    }

    public function test_security_headers_are_present_on_responses(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-XSS-Protection', '1; mode=block');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Content-Security-Policy');
    }

    public function test_sanctum_api_enforces_tenant_and_module_access(): void
    {
        $moduleManager = app(ModuleManager::class);
        $moduleManager->syncSystemModules();

        $acme = Tenant::create(['name' => 'Acme', 'slug' => 'acme', 'status' => 'active']);
        $user = User::factory()->create(['current_tenant_id' => $acme->id]);
        $user->tenants()->attach($acme->id, ['role' => TenantRole::Admin->value, 'is_default' => true]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('tenant.slug', 'acme')
            ->assertJsonPath('role', 'admin');

        $this->getJson('/api/v1/modules')
            ->assertOk();

        $moduleManager->setForTenant('public_api', $acme, false);

        $this->getJson('/api/v1/modules')
            ->assertForbidden();
    }
}
