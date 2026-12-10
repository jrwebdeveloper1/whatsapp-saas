<?php

namespace Tests\Feature;

use App\Enums\TenantRole;
use App\Livewire\SuperAdmin\SystemSettings;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ModuleManager;
use App\Services\SettingsManager;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class SystemSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function createUsers(): array
    {
        app(ModuleManager::class)->syncSystemModules();

        $tenant = Tenant::create(['name' => 'HQ', 'slug' => 'hq', 'status' => 'active']);
        $superAdmin = User::factory()->create(['is_super_admin' => true, 'current_tenant_id' => $tenant->id]);
        $owner = User::factory()->create(['is_super_admin' => false, 'current_tenant_id' => $tenant->id]);
        $tenant->users()->attach($owner->id, ['role' => TenantRole::TenantOwner->value, 'is_default' => true]);

        return [$tenant, $superAdmin, $owner];
    }

    public function test_non_super_admin_receives_403_on_admin_settings(): void
    {
        [$tenant, , $owner] = $this->createUsers();

        $this->actingAs($owner)->get('/admin/settings')->assertForbidden();
    }

    public function test_settings_manager_encrypts_values_caches_in_settings_all_and_falls_back_to_env(): void
    {
        config(['services.meta.app_id' => 'env_fallback_app_id']);
        $manager = app(SettingsManager::class);

        // Fallback when DB is empty
        $this->assertSame('env_fallback_app_id', $manager->get('meta', 'app_id', config('services.meta.app_id')));

        // Store encrypted setting
        $manager->setMany('meta', [
            'app_id' => ['value' => 'db_override_app_id'],
            'app_secret' => ['value' => 'super_secret_meta_key', 'is_secret' => true],
        ]);

        $raw = DB::table('system_settings')->where('group', 'meta')->where('key', 'app_secret')->first();
        $this->assertNotSame('super_secret_meta_key', $raw->value);
        $this->assertTrue((bool) $raw->is_secret);

        $this->assertSame('db_override_app_id', config('services.meta.app_id'));
        $this->assertSame('super_secret_meta_key', config('services.meta.app_secret'));
        $this->assertTrue(Cache::has(SettingsManager::CACHE_KEY));
    }

    public function test_secret_masking_preserves_existing_secrets_and_audit_logs_only_key_names(): void
    {
        [$tenant, $superAdmin] = $this->createUsers();
        app(TenantContext::class)->setTenant($tenant);

        $manager = app(SettingsManager::class);
        $manager->setMany('meta', [
            'app_id' => ['value' => 'app_1'],
            'app_secret' => ['value' => 'ORIGINAL_SECRET_VALUE', 'is_secret' => true],
        ], $superAdmin->id);

        // Livewire mount must NOT expose plaintext secret
        $component = Livewire::actingAs($superAdmin)
            ->test(SystemSettings::class)
            ->assertSet('metaAppId', 'app_1')
            ->assertSet('metaAppSecret', '');

        $this->assertTrue($component->get('hasSecret')['meta.app_secret']);

        // Saving with empty metaAppSecret preserves ORIGINAL_SECRET_VALUE
        $component->set('metaAppId', 'app_2')->call('saveMeta');

        $this->assertSame('app_2', $manager->get('meta', 'app_id'));
        $this->assertSame('ORIGINAL_SECRET_VALUE', $manager->get('meta', 'app_secret'));

        // Submitting new non-empty secret overwrites it
        $component->set('metaAppSecret', 'NEW_SECRET_VALUE')->call('saveMeta');
        $this->assertSame('NEW_SECRET_VALUE', $manager->get('meta', 'app_secret'));

        // Audit log records key names only, never secret values
        $log = AuditLog::where('action', 'system_settings.updated')->latest('id')->firstOrFail();
        $this->assertContains('app_secret', $log->metadata['keys']);
        $serialized = json_encode($log->toArray());
        $this->assertStringNotContainsString('NEW_SECRET_VALUE', $serialized);
        $this->assertStringNotContainsString('ORIGINAL_SECRET_VALUE', $serialized);
    }
}
