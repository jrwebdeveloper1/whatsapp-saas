<?php

namespace Tests\Feature;

use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Jobs\ProcessMetaDataDeletionJob;
use App\Models\ChatbotFlow;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WabaAccount;
use App\Services\Contacts\PhoneNormalizer;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use App\Services\WhatsApp\MessageStatusTransition;
use App\Services\WhatsApp\WebhookEventProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function setupTenant(): array
    {
        app(ModuleManager::class)->syncSystemModules();

        $tenant = Tenant::create([
            'name' => 'Agency Corp',
            'slug' => 'agency-' . str()->random(4),
            'domain' => 'portal.agency-test.com',
            'status' => 'active',
            'settings_json' => [
                'white_label' => [
                    'brand_name' => 'AgencyWA',
                    'mail_from_address' => 'hello@agency-test.com',
                    'mail_from_name' => 'AgencyWA Support',
                ],
            ],
        ]);

        $owner = User::factory()->create(['current_tenant_id' => $tenant->id]);
        $tenant->users()->attach($owner->id, [
            'role' => TenantRole::TenantOwner->value,
            'is_default' => true,
            'joined_at' => now(),
        ]);

        $account = app(TenantContext::class)->runFor($tenant, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::TechProviderCloudApi,
            'waba_id' => 'waba-hard-1',
            'phone_number_id' => 'phone-hard-1',
            'access_token' => 'EAAG_HARD_TOKEN',
        ]));

        return [$tenant, $owner, $account];
    }

    public function test_meta_data_deletion_verifies_signed_request_and_serves_legal_pages(): void
    {
        config(['services.meta.app_secret' => 'meta-secret-legal']);
        Queue::fake([ProcessMetaDataDeletionJob::class]);

        $payload = rtrim(strtr(base64_encode(json_encode(['user_id' => 'fb_user_42'])), '+/', '-_'), '=');
        $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $payload, 'meta-secret-legal', true)), '+/', '-_'), '=');

        $response = $this->postJson('/api/meta/data-deletion', [
            'signed_request' => "{$sig}.{$payload}",
        ])->assertOk()->assertJsonStructure(['url', 'confirmation_code']);

        Queue::assertPushed(ProcessMetaDataDeletionJob::class);

        $code = $response->json('confirmation_code');
        $this->get("/meta/data-deletion/{$code}")->assertOk()->assertSee($code);
        $this->get('/privacy-policy')->assertOk();
        $this->get('/terms-of-service')->assertOk();

        $this->postJson('/api/meta/data-deletion', ['signed_request' => 'bad.sig'])->assertForbidden();
    }

    public function test_monotonic_status_state_machine_prevents_out_of_order_downgrades(): void
    {
        $sm = app(MessageStatusTransition::class);
        $this->assertTrue($sm->canTransition('sent', 'delivered'));
        $this->assertTrue($sm->canTransition('delivered', 'read'));
        $this->assertFalse($sm->canTransition('read', 'delivered'));
        $this->assertFalse($sm->canTransition('read', 'failed'));

        [$tenant, , $account] = $this->setupTenant();

        $msg = app(TenantContext::class)->runFor($tenant, function () use ($account) {
            $c = Contact::create(['waba_account_id' => $account->id, 'wa_id' => '16502530000']);
            $conv = Conversation::create(['waba_account_id' => $account->id, 'contact_id' => $c->id, 'status' => 'open']);

            return Message::create([
                'waba_account_id' => $account->id,
                'conversation_id' => $conv->id,
                'contact_id' => $c->id,
                'wamid' => 'wamid.mono.1',
                'direction' => 'outbound',
                'origin' => 'cloud_api',
                'type' => 'text',
                'status' => 'read',
                'read_at' => now(),
            ]);
        });

        app(WebhookEventProcessor::class)->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'statuses' => [['id' => 'wamid.mono.1', 'status' => 'delivered']],
                    ],
                ]],
            ]],
        ]);

        $this->assertSame('read', $msg->fresh()->status);
    }

    public function test_libphonenumber_normalizes_international_numbers_canonically(): void
    {
        $normalizer = app(PhoneNormalizer::class);
        $this->assertSame('+16502530000', $normalizer->toE164('(650) 253-0000', '1'));
        $this->assertSame('+447911123456', $normalizer->toE164('07911 123456', '44'));
    }

    public function test_white_label_cname_and_smtp_overrides_and_waba_switcher(): void
    {
        [$tenant, $owner, $account] = $this->setupTenant();
        app(ModuleManager::class)->setForTenant('white_label', $tenant, true);

        $this->actingAs($owner)
            ->get('http://portal.agency-test.com/m/white_label')
            ->assertOk();

        $this->assertSame('hello@agency-test.com', config('mail.from.address'));
        $this->assertSame('AgencyWA Support', config('mail.from.name'));

        app(TenantContext::class)->setTenant($tenant);
        $this->actingAs($owner)
            ->post('/waba/switch', ['waba_account_id' => $account->id])
            ->assertSessionHas('current_waba_account_id', $account->id);
    }

    public function test_chatbot_loop_breaker_and_stale_interactive_tap_routing(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.loop.1']]], 200)]);

        [$tenant, , $account] = $this->setupTenant();

        app(TenantContext::class)->runFor($tenant, function () use ($account) {
            ChatbotFlow::create([
                'waba_account_id' => $account->id,
                'name' => 'Loop Flow',
                'trigger_type' => 'keyword',
                'trigger_value' => 'ping',
                'is_active' => true,
                'nodes_json' => [
                    ['id' => 'n1', 'type' => 'trigger', 'data' => []],
                    ['id' => 'n2', 'type' => 'text_media', 'data' => ['text' => 'pong']],
                ],
                'edges_json' => [['source' => 'n1', 'target' => 'n2']],
            ]);
        });

        $processor = app(WebhookEventProcessor::class);

        for ($i = 1; $i <= 3; $i++) {
            $processor->process([
                'entry' => [[
                    'id' => $account->waba_id,
                    'changes' => [[
                        'field' => 'messages',
                        'value' => [
                            'metadata' => ['phone_number_id' => $account->phone_number_id],
                            'messages' => [[
                                'id' => "wamid.ping.{$i}",
                                'from' => '16502530001',
                                'timestamp' => (string) now()->timestamp,
                                'type' => 'text',
                                'text' => ['body' => 'ping'],
                            ]],
                        ],
                    ]],
                ]],
            ]);
        }

        $conv = Conversation::withoutGlobalScopes()->firstOrFail();
        $this->assertTrue($conv->bot_paused);
        $this->assertSame('loop_breaker', $conv->bot_paused_by);

        // Stale interactive tap for a different contact with no active session -> routes to Shared Inbox
        $processor->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'messages' => [[
                            'id' => 'wamid.stale.1',
                            'from' => '16502530002',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'interactive',
                            'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'old_btn', 'title' => 'Old']],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $staleConv = Conversation::withoutGlobalScopes()->whereHas('contact', fn ($q) => $q->where('wa_id', '16502530002'))->firstOrFail();
        $this->assertNotNull($staleConv->assigned_agent_id);
    }
}
