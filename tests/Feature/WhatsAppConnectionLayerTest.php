<?php

namespace Tests\Feature;

use App\Contracts\WhatsAppClientInterface;
use App\Enums\HistorySyncStatus;
use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Enums\WabaQualityRating;
use App\Livewire\Settings\WhatsAppConnections;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WabaAccount;
use App\Notifications\CoexistenceHeartbeatAlert;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppConnectionLayerTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantWithOwner(string $name = 'Acme Corp'): array
    {
        $tenant = Tenant::create([
            'name' => $name,
            'slug' => str()->slug($name) . '-' . str()->random(4),
            'status' => 'active',
        ]);

        $owner = User::factory()->create([
            'current_tenant_id' => $tenant->id,
        ]);

        $tenant->users()->attach($owner->id, [
            'role' => TenantRole::TenantOwner->value,
            'is_default' => true,
            'joined_at' => now(),
        ]);

        return [$tenant, $owner];
    }

    public function test_waba_account_encrypts_tokens_hides_them_from_array_and_enforces_tenant_isolation(): void
    {
        [$acme, $acmeOwner] = $this->createTenantWithOwner('Acme');
        [$beta] = $this->createTenantWithOwner('Beta');

        $tenantContext = app(TenantContext::class);

        $acmeAccount = $tenantContext->runFor($acme, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::DirectCloudApi,
            'waba_id' => '111222333',
            'phone_number_id' => '444555666',
            'access_token' => 'EAAG_SECRET_ACME_TOKEN',
            'webhook_verify_token' => 'verify_acme_secret',
        ]));

        $tenantContext->runFor($beta, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::DirectCloudApi,
            'waba_id' => '777888999',
            'phone_number_id' => '000111222',
            'access_token' => 'EAAG_SECRET_BETA_TOKEN',
        ]));

        $raw = DB::table('waba_accounts')->where('id', $acmeAccount->id)->first();
        $this->assertNotSame('EAAG_SECRET_ACME_TOKEN', $raw->access_token);
        $this->assertNotSame('verify_acme_secret', $raw->webhook_verify_token);

        $this->assertSame('EAAG_SECRET_ACME_TOKEN', $acmeAccount->fresh()->access_token);
        $this->assertArrayNotHasKey('access_token', $acmeAccount->toArray());
        $this->assertArrayNotHasKey('webhook_verify_token', $acmeAccount->toArray());

        $tenantContext->runFor($acme, function () {
            $visible = WabaAccount::all();
            $this->assertCount(1, $visible);
            $this->assertSame('444555666', $visible->first()->phone_number_id);
        });
    }

    public function test_meta_cloud_driver_uses_runtime_tenant_credentials_for_messaging(): void
    {
        [$acme] = $this->createTenantWithOwner('Acme');
        [$beta] = $this->createTenantWithOwner('Beta');

        $acmeAccount = app(TenantContext::class)->runFor($acme, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::DirectCloudApi,
            'waba_id' => '1001',
            'phone_number_id' => '2001',
            'access_token' => 'TOKEN_ACME_RUNTIME',
        ]));

        $betaAccount = app(TenantContext::class)->runFor($beta, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::DirectCloudApi,
            'waba_id' => '1002',
            'phone_number_id' => '2002',
            'access_token' => 'TOKEN_BETA_RUNTIME',
        ]));

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.123']]], 200),
        ]);

        $manager = app(WhatsAppManager::class);
        $manager->driver($acmeAccount)->sendTextMessage('15551234567', 'Hello from Acme');
        $manager->driver($betaAccount)->sendTextMessage('15559876543', 'Hello from Beta');

        Http::assertSent(fn (HttpRequest $req) => str_contains($req->url(), '/2001/messages')
            && $req->hasHeader('Authorization', 'Bearer TOKEN_ACME_RUNTIME'));

        Http::assertSent(fn (HttpRequest $req) => str_contains($req->url(), '/2002/messages')
            && $req->hasHeader('Authorization', 'Bearer TOKEN_BETA_RUNTIME'));
    }

    public function test_mode_a_direct_cloud_api_wizard_and_webhook_verification(): void
    {
        [$acme, $owner] = $this->createTenantWithOwner('Acme');
        app(TenantContext::class)->setTenant($acme);

        Http::fake([
            'https://graph.facebook.com/*/444555666*' => Http::response([
                'id' => '444555666',
                'display_phone_number' => '+1 555-019-9999',
                'quality_rating' => 'GREEN',
                'messaging_limit_tier' => 'TIER_10K',
            ], 200),
        ]);

        $component = Livewire::actingAs($owner)
            ->test(WhatsAppConnections::class)
            ->set('activeTab', 'direct')
            ->set('wabaId', '111222333')
            ->set('phoneNumberId', '444555666')
            ->set('accessToken', 'EAAG_PERMANENT_SYSTEM_USER_TOKEN')
            ->call('saveDirectConnection')
            ->assertSet('directWizardStep', 2);

        $account = WabaAccount::forTenant($acme)->firstOrFail();
        $this->assertSame(WabaConnectionMode::DirectCloudApi, $account->connection_mode);
        $this->assertNotEmpty($account->webhook_verify_token);

        $component->call('testConnection', $account->id)
            ->assertSet('directWizardStep', 3)
            ->assertSet('lastTestStatus', 'success');

        $account->refresh();
        $this->assertSame('+1 555-019-9999', $account->display_phone);
        $this->assertSame(WabaQualityRating::Green, $account->quality_rating);
        $this->assertSame('TIER_10K', $account->messaging_tier);

        // Verify webhook GET challenge
        $this->get('/api/webhooks/whatsapp/' . $account->id . '?hub.mode=subscribe&hub.verify_token=' . $account->webhook_verify_token . '&hub.challenge=CHALLENGE_OK')
            ->assertOk()
            ->assertSee('CHALLENGE_OK');

        $this->get('/api/webhooks/whatsapp/' . $account->id . '?hub.mode=subscribe&hub.verify_token=WRONG_TOKEN&hub.challenge=CHALLENGE_OK')
            ->assertForbidden();
    }

    public function test_mode_b_embedded_signup_coexistence_is_gated_by_coexistence_module(): void
    {
        [$acme, $owner] = $this->createTenantWithOwner('Acme');
        app(TenantContext::class)->setTenant($acme);

        $moduleManager = app(ModuleManager::class);
        $moduleManager->syncSystemModules();
        $moduleManager->setForTenant('coexistence', $acme, false);

        Livewire::actingAs($owner)
            ->test(WhatsAppConnections::class)
            ->call('completeEmbeddedSignup', 'auth-code-123', 'waba-999', 'phone-999', true);

        $this->assertDatabaseCount('waba_accounts', 0);
    }

    public function test_mode_b_embedded_signup_exchanges_token_subscribes_webhooks_and_triggers_coexistence_sync(): void
    {
        config([
            'services.meta.app_id' => 'meta-app-123',
            'services.meta.app_secret' => 'meta-secret-456',
            'services.meta.graph_version' => 'v21.0',
        ]);

        [$acme, $owner] = $this->createTenantWithOwner('Acme');
        app(TenantContext::class)->setTenant($acme);

        $moduleManager = app(ModuleManager::class);
        $moduleManager->syncSystemModules();
        $moduleManager->setForTenant('coexistence', $acme, true);

        Http::fake([
            'https://graph.facebook.com/v21.0/oauth/access_token*' => Http::response([
                'access_token' => 'EAAG_EXCHANGED_BUSINESS_TOKEN',
                'token_type' => 'bearer',
            ], 200),
            'https://graph.facebook.com/v21.0/waba-coex-1/subscribed_apps' => Http::response(['success' => true], 200),
            'https://graph.facebook.com/v21.0/phone-coex-1/smb_app_data' => Http::response(['success' => true], 200),
            'https://graph.facebook.com/v21.0/phone-coex-1*' => Http::response([
                'display_phone_number' => '+1 555-888-7777',
                'quality_rating' => 'GREEN',
                'messaging_limit_tier' => 'TIER_1K',
            ], 200),
        ]);

        Livewire::actingAs($owner)
            ->test(WhatsAppConnections::class)
            ->call('completeEmbeddedSignup', 'code-xyz', 'waba-coex-1', 'phone-coex-1', true);

        $account = WabaAccount::forTenant($acme)->where('phone_number_id', 'phone-coex-1')->firstOrFail();
        $this->assertSame(WabaConnectionMode::TechProviderCoexistence, $account->connection_mode);
        $this->assertSame('EAAG_EXCHANGED_BUSINESS_TOKEN', $account->access_token);
        $this->assertSame(HistorySyncStatus::Syncing, $account->history_sync_status);

        Http::assertSent(fn (HttpRequest $req) => str_contains($req->url(), '/waba-coex-1/subscribed_apps') && $req->method() === 'POST');
        Http::assertSent(fn (HttpRequest $req) => str_contains($req->url(), '/phone-coex-1/smb_app_data') && $req['sync_type'] === 'smb_app_state_sync');
        Http::assertSent(fn (HttpRequest $req) => str_contains($req->url(), '/phone-coex-1/smb_app_data') && $req['sync_type'] === 'history');

        // Simulate webhook history completion + echo heartbeat
        $this->postJson('/api/webhooks/whatsapp/' . $account->id, [
            'entry' => [[
                'changes' => [[
                    'field' => 'history',
                    'value' => ['progress' => 100, 'status' => 'COMPLETED'],
                ]],
            ]],
        ])->assertOk();

        $account->refresh();
        $this->assertSame(HistorySyncStatus::Completed, $account->history_sync_status);
        $this->assertSame(100, $account->history_sync_progress);
    }

    public function test_coexistence_heartbeat_command_alerts_at_day_10_and_day_13_without_duplicates(): void
    {
        Notification::fake();

        [$tenantDay5, $owner5] = $this->createTenantWithOwner('Fresh Tenant');
        [$tenantDay10, $owner10] = $this->createTenantWithOwner('Day 10 Tenant');
        [$tenantDay13, $owner13] = $this->createTenantWithOwner('Day 13 Tenant');

        $ctx = app(TenantContext::class);

        $ctx->runFor($tenantDay5, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::TechProviderCoexistence,
            'waba_id' => 'w-5',
            'phone_number_id' => 'p-5',
            'access_token' => 'token-5',
            'last_app_echo_at' => now()->subDays(5),
        ]));

        $ctx->runFor($tenantDay10, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::TechProviderCoexistence,
            'waba_id' => 'w-10',
            'phone_number_id' => 'p-10',
            'access_token' => 'token-10',
            'last_app_echo_at' => now()->subDays(10),
        ]));

        $ctx->runFor($tenantDay13, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::TechProviderCoexistence,
            'waba_id' => 'w-13',
            'phone_number_id' => 'p-13',
            'access_token' => 'token-13',
            'last_app_echo_at' => now()->subDays(13),
        ]));

        $this->artisan('coexistence:check-heartbeat')->assertSuccessful();

        Notification::assertNothingSentTo($owner5);
        Notification::assertSentTo($owner10, CoexistenceHeartbeatAlert::class, fn ($n) => $n->day === 10);
        Notification::assertSentTo($owner13, CoexistenceHeartbeatAlert::class, fn ($n) => $n->day === 13);

        // Re-running should not send duplicate alerts
        Notification::fake();
        $this->artisan('coexistence:check-heartbeat')->assertSuccessful();
        Notification::assertNothingSent();
    }

    public function test_graduate_to_full_cloud_api_switches_mode_and_preserves_synced_data(): void
    {
        [$acme, $owner] = $this->createTenantWithOwner('Acme');
        app(TenantContext::class)->setTenant($acme);

        $account = WabaAccount::create([
            'connection_mode' => WabaConnectionMode::TechProviderCoexistence,
            'waba_id' => 'waba-grad-1',
            'phone_number_id' => 'phone-grad-1',
            'display_phone' => '+1 555-333-4444',
            'access_token' => 'EAAG_GRAD_TOKEN',
            'history_sync_status' => HistorySyncStatus::Completed,
            'history_sync_progress' => 100,
            'last_app_echo_at' => now()->subDays(11),
            'coexistence_alert_day10_sent_at' => now()->subDay(),
        ]);

        Livewire::actingAs($owner)
            ->test(WhatsAppConnections::class)
            ->call('graduateAccount', $account->id);

        $account->refresh();
        $this->assertSame(WabaConnectionMode::TechProviderCloudApi, $account->connection_mode);
        $this->assertSame('waba-grad-1', $account->waba_id);
        $this->assertSame('phone-grad-1', $account->phone_number_id);
        $this->assertSame('EAAG_GRAD_TOKEN', $account->access_token);
        $this->assertSame(HistorySyncStatus::Completed, $account->history_sync_status);
        $this->assertSame(100, $account->history_sync_progress);
        $this->assertNull($account->coexistence_alert_day10_sent_at);

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $acme->id,
            'action' => 'waba.graduated_to_cloud_api',
            'auditable_id' => $account->id,
        ]);
    }
}
