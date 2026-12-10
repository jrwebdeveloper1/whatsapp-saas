<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Jobs\DispatchCampaignJob;
use App\Jobs\SendCampaignBatchJob;
use App\Livewire\Auth\Login;
use App\Livewire\SuperAdmin\CustomerDirectory;
use App\Models\Campaign;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantApiKey;
use App\Models\User;
use App\Models\WabaAccount;
use App\Models\WalletTransaction;
use App\Notifications\TenantWelcomeNotification;
use App\Services\Billing\WalletService;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class SuperAdminCustomerProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdminAndDefaultTenant(): array
    {
        app(ModuleManager::class)->syncSystemModules();

        $tenant = Tenant::create(['name' => 'HQ', 'slug' => 'hq', 'status' => 'active']);
        $superAdmin = User::factory()->create([
            'is_super_admin' => true,
            'current_tenant_id' => $tenant->id,
        ]);
        $tenant->users()->attach($superAdmin->id, [
            'role' => TenantRole::SuperAdmin->value,
            'is_default' => true,
            'joined_at' => now(),
        ]);

        return [$superAdmin, $tenant];
    }

    public function test_non_super_admin_receives_403_on_admin_tenants(): void
    {
        app(ModuleManager::class)->syncSystemModules();

        $tenant = Tenant::create(['name' => 'Acme', 'slug' => 'acme', 'status' => 'active']);
        $owner = User::factory()->create(['is_super_admin' => false, 'current_tenant_id' => $tenant->id]);
        $tenant->users()->attach($owner->id, ['role' => TenantRole::TenantOwner->value, 'is_default' => true]);

        $this->actingAs($owner)->get('/admin/tenants')->assertForbidden();
    }

    public function test_create_customer_provisions_tenant_owner_modules_wallet_audit_and_signed_welcome_invite(): void
    {
        Notification::fake();
        [$superAdmin, $hq] = $this->createSuperAdminAndDefaultTenant();

        $plan = Plan::create([
            'name' => 'Growth',
            'slug' => 'growth',
            'price_monthly_cents' => 9900,
            'max_agents' => 10,
            'max_waba_numbers' => 3,
            'max_contacts' => 10000,
            'max_active_flows' => 10,
            'included_modules_json' => ['shared_inbox', 'contacts', 'campaigns', 'billing_invoicing'],
        ]);

        app(TenantContext::class)->setTenant($hq);

        Livewire::actingAs($superAdmin)
            ->test(CustomerDirectory::class)
            ->call('openCreateModal')
            ->set('businessName', 'Nova Retail')
            ->set('ownerName', 'Sarah Connor')
            ->set('ownerEmail', 'sarah@novaretail.test')
            ->set('ownerPhone', '+15550009999')
            ->set('planId', (string) $plan->id)
            ->set('initialWalletDollars', 50)
            ->call('createCustomer');

        $tenant = Tenant::where('name', 'Nova Retail')->firstOrFail();
        $owner = User::where('email', 'sarah@novaretail.test')->firstOrFail();

        $this->assertTrue($owner->hasTenantRole($tenant, TenantRole::TenantOwner));
        $this->assertSame(
            $plan->id,
            app(TenantContext::class)->runFor($tenant, fn () => $tenant->subscription?->plan_id)
        );
        $this->assertTrue(app(ModuleManager::class)->isEnabled('campaigns', $tenant));
        $this->assertFalse(app(ModuleManager::class)->isEnabled('white_label', $tenant));
        $this->assertSame(5000, app(WalletService::class)->getBalance($tenant));

        $this->assertDatabaseHas('wallet_transactions', [
            'tenant_id' => $tenant->id,
            'type' => 'topup',
            'amount_cents' => 5000,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'action' => 'tenant.provisioned',
        ]);

        Notification::assertSentTo($owner, TenantWelcomeNotification::class);

        // Verify signed 48h password setup link works
        $setupUrl = URL::temporarySignedRoute('password.setup', now()->addHours(48), ['user' => $owner->id]);
        $this->get($setupUrl)->assertOk()->assertSee('sarah@novaretail.test');

        $this->post($setupUrl, [
            'password' => 'NewSecurePass123!',
            'password_confirmation' => 'NewSecurePass123!',
        ])->assertRedirect(route('dashboard'));

        $this->assertTrue(Hash::check('NewSecurePass123!', $owner->fresh()->password));
    }

    public function test_suspended_tenant_is_blocked_from_login_dashboard_api_and_campaigns(): void
    {
        [$superAdmin, $hq] = $this->createSuperAdminAndDefaultTenant();

        $tenant = Tenant::create(['name' => 'Blocked Co', 'slug' => 'blocked-co', 'status' => 'active']);
        $owner = User::factory()->create([
            'email' => 'owner@blocked.test',
            'password' => Hash::make('secret123'),
            'current_tenant_id' => $tenant->id,
        ]);
        $tenant->users()->attach($owner->id, ['role' => TenantRole::TenantOwner->value, 'is_default' => true]);

        $account = app(TenantContext::class)->runFor($tenant, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::TechProviderCloudApi,
            'waba_id' => 'waba-blk-1',
            'phone_number_id' => 'phone-blk-1',
            'access_token' => 'EAAG_BLK',
        ]));

        $campaign = app(TenantContext::class)->runFor($tenant, fn () => Campaign::create([
            'waba_account_id' => $account->id,
            'name' => 'Blocked Camp',
            'status' => CampaignStatus::Scheduled,
        ]));

        [, $apiKey] = TenantApiKey::issue($tenant->id, 'CRM');

        app(TenantContext::class)->setTenant($hq);

        // Suspend via CustomerDirectory
        Livewire::actingAs($superAdmin)
            ->test(CustomerDirectory::class)
            ->call('suspendTenant', $tenant->id);

        $this->assertTrue($tenant->fresh()->isSuspended());

        // 1. Login blocked
        Livewire::test(Login::class)
            ->set('email', 'owner@blocked.test')
            ->set('password', 'secret123')
            ->call('authenticate')
            ->assertHasErrors('email');

        // 2. Dashboard blocked (403)
        $this->actingAs($owner)->get('/dashboard')->assertForbidden();

        // 3. Public API blocked (403)
        $this->withToken($apiKey)->getJson('/api/v1/templates')->assertForbidden();

        // 4. Campaign dispatch blocked
        Queue::fake([SendCampaignBatchJob::class]);
        (new DispatchCampaignJob($campaign->id, $tenant->id))->handle();
        Queue::assertNothingPushed();

        // Reactivate restores access
        Livewire::actingAs($superAdmin)
            ->test(CustomerDirectory::class)
            ->call('reactivateTenant', $tenant->id);

        $this->actingAs($owner)->get('/dashboard')->assertOk();
        $this->withToken($apiKey)->getJson('/api/v1/templates')->assertOk();
    }

    public function test_manual_wallet_adjustment_and_safe_support_impersonation_logging(): void
    {
        [$superAdmin, $hq] = $this->createSuperAdminAndDefaultTenant();
        $customer = Tenant::create(['name' => 'Acme Support', 'slug' => 'acme-support', 'status' => 'active']);

        app(TenantContext::class)->setTenant($hq);

        // Wallet adjustment
        Livewire::actingAs($superAdmin)
            ->test(CustomerDirectory::class)
            ->call('openWalletModal', $customer->id)
            ->set('adjustType', 'credit')
            ->set('adjustAmountDollars', 75)
            ->set('adjustReason', 'SLA goodwill credit')
            ->call('submitWalletAdjustment');

        $this->assertSame(7500, app(WalletService::class)->getBalance($customer));
        $this->assertDatabaseHas('wallet_transactions', [
            'tenant_id' => $customer->id,
            'description' => 'SLA goodwill credit',
            'amount_cents' => 7500,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $customer->id,
            'action' => 'wallet.manual_adjustment',
        ]);

        // Support impersonation start -> banner -> exit
        Livewire::actingAs($superAdmin)
            ->test(CustomerDirectory::class)
            ->call('startImpersonation', $customer->id)
            ->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $customer->id,
            'action' => 'support.impersonation_started',
            'user_id' => $superAdmin->id,
        ]);

        $this->actingAs($superAdmin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Impersonating')
            ->assertSee('Acme Support')
            ->assertSee('Exit Impersonation');

        $this->actingAs($superAdmin)
            ->post('/admin/impersonation/exit')
            ->assertRedirect(route('admin.tenants'));

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $customer->id,
            'action' => 'support.impersonation_exited',
            'user_id' => $superAdmin->id,
        ]);
    }
}
