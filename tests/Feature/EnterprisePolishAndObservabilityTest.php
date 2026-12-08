<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Exceptions\WhatsAppApiException;
use App\Jobs\ProcessMetaWebhookJob;
use App\Livewire\GlobalSearch;
use App\Livewire\Modules\TemplateBuilder;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\Message;
use App\Models\Plan;
use App\Models\TeamInvitation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WabaAccount;
use App\Models\WhatsAppTemplate;
use App\Services\Auth\TotpService;
use App\Services\Billing\PlanQuotaService;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use App\Services\WhatsApp\FakeMetaDriver;
use App\Services\WhatsApp\MetaCapiService;
use App\Services\WhatsApp\MetaCloudDriver;
use App\Services\WhatsApp\WebhookEventProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class EnterprisePolishAndObservabilityTest extends TestCase
{
    use RefreshDatabase;

    private function setupTenant(): array
    {
        app(ModuleManager::class)->syncSystemModules();

        $tenant = Tenant::create([
            'name' => 'Enterprise Corp',
            'slug' => 'ent-' . str()->random(4),
            'status' => 'active',
        ]);

        $owner = User::factory()->create(['current_tenant_id' => $tenant->id]);
        $tenant->users()->attach($owner->id, [
            'role' => TenantRole::TenantOwner->value,
            'is_default' => true,
            'joined_at' => now(),
        ]);

        $account = app(TenantContext::class)->runFor($tenant, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::TechProviderCloudApi,
            'waba_id' => 'waba-ent-1',
            'phone_number_id' => 'phone-ent-1',
            'access_token' => 'EAAG_ENT_TOKEN',
            'messaging_tier' => 'TIER_250',
        ]));

        return [$tenant, $owner, $account];
    }

    public function test_plan_quotas_sync_modules_and_enforce_limits(): void
    {
        [$tenant, , $account] = $this->setupTenant();
        app(ModuleManager::class)->setForTenant('billing_invoicing', $tenant, true);

        $plan = Plan::create([
            'name' => 'Starter',
            'slug' => 'starter',
            'price_monthly_cents' => 2900,
            'max_agents' => 1,
            'max_waba_numbers' => 1,
            'max_contacts' => 100,
            'max_active_flows' => 1,
            'included_modules_json' => ['shared_inbox', 'contacts', 'billing_invoicing'],
        ]);

        $quotaService = app(PlanQuotaService::class);
        $quotaService->assignPlan($tenant, $plan);

        $this->assertTrue(app(ModuleManager::class)->isEnabled('shared_inbox', $tenant));
        $this->assertFalse(app(ModuleManager::class)->isEnabled('campaigns', $tenant));
        $this->assertFalse($quotaService->canAddResource($tenant, 'waba_numbers'));

        $this->expectException(RuntimeException::class);
        $quotaService->assertWithinQuota($tenant, 'agents');
    }

    public function test_signed_team_invitation_granular_permissions_and_totp_2fa(): void
    {
        [$tenant] = $this->setupTenant();
        $invitee = User::factory()->create(['email' => 'agent@example.com']);

        $inv = TeamInvitation::create([
            'tenant_id' => $tenant->id,
            'email' => 'agent@example.com',
            'role' => TenantRole::Agent->value,
            'permissions_json' => ['inbox.reply'],
            'token' => 'tok_' . str()->random(24),
            'expires_at' => now()->addDay(),
        ]);

        $url = URL::temporarySignedRoute('invitations.accept', $inv->expires_at, ['token' => $inv->token]);
        $this->actingAs($invitee)->get($url)->assertRedirect(route('dashboard'));

        $this->assertTrue($invitee->hasTenantPermission($tenant, 'inbox.reply'));
        $this->assertFalse($invitee->hasTenantPermission($tenant, 'campaigns.launch'));

        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();
        $code = $totp->currentCode($secret);
        $this->assertTrue($totp->verifyCode($secret, $code));
        $this->assertFalse($totp->verifyCode($secret, '000000'));
    }

    public function test_oauth_190_interceptor_marks_token_expired_and_pauses_campaigns(): void
    {
        [$tenant, , $account] = $this->setupTenant();

        $campaign = app(TenantContext::class)->runFor($tenant, fn () => Campaign::create([
            'waba_account_id' => $account->id,
            'name' => 'Running Camp',
            'status' => CampaignStatus::Running,
        ]));

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'error' => ['message' => 'Error validating access token', 'code' => 190],
            ], 401),
        ]);

        try {
            app(MetaCloudDriver::class)->forAccount($account)->testConnection();
            $this->fail('Expected WhatsAppApiException');
        } catch (WhatsAppApiException $e) {
            $this->assertSame(190, $e->metaErrorCode);
        }

        $this->assertTrue($account->fresh()->token_expired);
        $this->assertSame(CampaignStatus::Paused, $campaign->fresh()->status);
    }

    public function test_rich_messages_carousel_lto_otp_templates_and_meta_capi(): void
    {
        config(['services.meta.pixel_id' => 'pixel_123', 'services.meta.capi_token' => 'capi_tok']);
        [$tenant, $owner, $account] = $this->setupTenant();

        $processor = app(WebhookEventProcessor::class);

        // Quoted reply + Location + Reaction
        $processor->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'messages' => [
                            [
                                'id' => 'wamid.loc.1',
                                'from' => '15553334444',
                                'timestamp' => (string) now()->timestamp,
                                'type' => 'location',
                                'context' => ['id' => 'wamid.prev.1'],
                                'location' => ['name' => 'HQ', 'latitude' => '37.4', 'longitude' => '-122.1'],
                            ],
                            [
                                'id' => 'wamid.react.1',
                                'from' => '15553334444',
                                'timestamp' => (string) now()->timestamp,
                                'type' => 'reaction',
                                'reaction' => ['message_id' => 'wamid.loc.1', 'emoji' => '👍'],
                            ],
                        ],
                    ],
                ]],
            ]],
        ]);

        $locMsg = Message::withoutGlobalScopes()->where('wamid', 'wamid.loc.1')->firstOrFail();
        $this->assertSame('wamid.prev.1', $locMsg->context_wamid);
        $this->assertSame('👍', $locMsg->reaction_emoji);
        $this->assertStringContainsString('HQ', $locMsg->body);

        // Carousel + LTO template builder
        app(TenantContext::class)->setTenant($tenant);
        $tb = Livewire::actingAs($owner)
            ->test(TemplateBuilder::class)
            ->set('ltoEnabled', true)
            ->call('addCarouselCard');
        $components = $tb->instance()->buildComponentsPayload();
        $types = array_column($components, 'type');
        $this->assertContains('LIMITED_TIME_OFFER', $types);
        $this->assertContains('CAROUSEL', $types);

        // Meta CAPI
        Http::fake(['https://graph.facebook.com/*/pixel_123/events' => Http::response(['events_received' => 1], 200)]);
        $capiRes = app(MetaCapiService::class)->sendConversion($account, 'Purchase', 'CTWA_CLID_999', 49.99, 'USD');
        $this->assertSame(1, $capiRes['events_received']);
        Http::assertSent(fn (HttpRequest $req) => $req['data'][0]['user_data']['ctwa_clid'] === 'CTWA_CLID_999');
    }

    public function test_global_search_fake_driver_simulator_pulse_gate_and_s3_backup(): void
    {
        Storage::fake('s3');
        config(['filesystems.media_disk' => 's3']);

        [$tenant, $owner, $account] = $this->setupTenant();
        $superAdmin = User::factory()->create(['is_super_admin' => true]);

        app(TenantContext::class)->runFor($tenant, function () use ($account) {
            Contact::create(['waba_account_id' => $account->id, 'wa_id' => '15556667777', 'phone_e164' => '+15556667777', 'name' => 'Searchable Alice']);
            WhatsAppTemplate::create(['waba_account_id' => $account->id, 'name' => 'searchable_promo', 'status' => 'APPROVED']);
        });

        app(TenantContext::class)->setTenant($tenant);

        Livewire::actingAs($owner)
            ->test(GlobalSearch::class)
            ->set('query', 'Searchable')
            ->assertSee('Searchable Alice')
            ->assertSee('searchable_promo');

        // FakeMetaDriver
        $fake = app(FakeMetaDriver::class)->forAccount($account);
        $this->assertArrayHasKey('messages', $fake->sendTextMessage('15556667777', 'Offline test'));

        // Webhook simulator
        Queue::fake([ProcessMetaWebhookJob::class]);
        $this->artisan('whatsapp:simulate-webhook', ['type' => 'messages', '--waba' => $account->waba_id, '--phone' => $account->phone_number_id])
            ->assertSuccessful();
        Queue::assertPushedOn('webhooks-realtime', ProcessMetaWebhookJob::class);

        // Pulse gate + alerts + S3 backup
        $this->assertTrue(Gate::forUser($superAdmin)->allows('viewPulse'));
        $this->assertFalse(Gate::forUser($owner)->allows('viewPulse'));

        $this->artisan('pulse:check-alerts')->assertSuccessful();
        $this->artisan('backup:database-s3')->assertSuccessful();
        $this->assertNotEmpty(Storage::disk('s3')->files('backups'));
    }
}
