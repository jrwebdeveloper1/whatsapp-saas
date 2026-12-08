<?php

namespace Tests\Feature;

use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Livewire\Modules\ChatbotBuilder;
use App\Livewire\Modules\SharedInbox;
use App\Models\ChatbotFlow;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WabaAccount;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use App\Services\WhatsApp\WebhookEventProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SharedInboxAndChatbotTest extends TestCase
{
    use RefreshDatabase;

    private function setupTenantWithAgents(): array
    {
        app(ModuleManager::class)->syncSystemModules();

        $tenant = Tenant::create([
            'name' => 'Inbox Corp',
            'slug' => 'inbox-' . str()->random(4),
            'status' => 'active',
        ]);

        $agent1 = User::factory()->create(['current_tenant_id' => $tenant->id, 'name' => 'Agent One']);
        $agent2 = User::factory()->create(['current_tenant_id' => $tenant->id, 'name' => 'Agent Two']);

        $tenant->users()->attach($agent1->id, ['role' => TenantRole::Agent->value, 'is_default' => true, 'joined_at' => now()]);
        $tenant->users()->attach($agent2->id, ['role' => TenantRole::Agent->value, 'is_default' => true, 'joined_at' => now()]);

        $account = app(TenantContext::class)->runFor($tenant, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::TechProviderCoexistence,
            'waba_id' => 'waba-inbox-1',
            'phone_number_id' => 'phone-inbox-1',
            'access_token' => 'EAAG_INBOX_TOKEN',
        ]));

        return [$tenant, $agent1, $agent2, $account];
    }

    public function test_coexistence_mobile_echo_pauses_bot_and_does_not_extend_24h_window(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.bot.1']]], 200)]);

        [$tenant, , , $account] = $this->setupTenantWithAgents();

        app(TenantContext::class)->runFor($tenant, function () use ($account) {
            ChatbotFlow::create([
                'waba_account_id' => $account->id,
                'name' => 'Greeting Bot',
                'trigger_type' => 'keyword',
                'trigger_value' => 'hello',
                'is_active' => true,
                'nodes_json' => [
                    ['id' => 'n1', 'type' => 'trigger', 'data' => []],
                    ['id' => 'n2', 'type' => 'text_media', 'data' => ['text' => 'Bot auto-reply!']],
                ],
                'edges_json' => [['source' => 'n1', 'target' => 'n2']],
            ]);
        });

        $processor = app(WebhookEventProcessor::class);

        // 1. Customer sends "hello" -> sets 24h window & bot replies once
        $processor->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'messages' => [[
                            'id' => 'wamid.cust.1',
                            'from' => '15559991111',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'hello'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $conv = Conversation::withoutGlobalScopes()->firstOrFail();
        $this->assertFalse($conv->bot_paused);
        $this->assertNotNull($conv->window_expires_at);
        $this->assertSame(1, Message::withoutGlobalScopes()->where('origin', 'cloud_api_bot')->count());

        // Expire the 24h window manually to prove mobile echo does NOT extend it
        $expiredAt = now()->subHours(2);
        $conv->forceFill(['window_expires_at' => $expiredAt])->save();

        // 2. Owner replies from mobile app (smb_message_echoes)
        $processor->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'smb_message_echoes',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'message_echoes' => [[
                            'id' => 'wamid.echo.99',
                            'to' => '15559991111',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'Hey, owner here on my phone!'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $conv->refresh();
        $this->assertTrue($conv->bot_paused);
        $this->assertSame('mobile_app', $conv->bot_paused_by);
        $this->assertSame($expiredAt->timestamp, $conv->window_expires_at->timestamp);

        // 3. Customer says "hello" again -> bot must NOT reply because bot_paused = true
        $processor->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'messages' => [[
                            'id' => 'wamid.cust.2',
                            'from' => '15559991111',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'hello again'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $this->assertSame(1, Message::withoutGlobalScopes()->where('origin', 'cloud_api_bot')->count());
    }

    public function test_round_robin_assignment_and_shared_inbox_window_lock(): void
    {
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.agent.1']]], 200)]);

        [$tenant, $agent1, $agent2, $account] = $this->setupTenantWithAgents();
        $processor = app(WebhookEventProcessor::class);

        // First customer -> Agent 1, Second customer -> Agent 2
        foreach (['15550001', '15550002'] as $idx => $waId) {
            $processor->process([
                'entry' => [[
                    'id' => $account->waba_id,
                    'changes' => [[
                        'field' => 'messages',
                        'value' => [
                            'metadata' => ['phone_number_id' => $account->phone_number_id],
                            'messages' => [[
                                'id' => 'wamid.rr.' . $idx,
                                'from' => $waId,
                                'timestamp' => (string) now()->timestamp,
                                'type' => 'text',
                                'text' => ['body' => 'Need help'],
                            ]],
                        ],
                    ]],
                ]],
            ]);
        }

        $convs = Conversation::withoutGlobalScopes()->orderBy('id')->get();
        $this->assertSame($agent1->id, $convs[0]->assigned_agent_id);
        $this->assertSame($agent2->id, $convs[1]->assigned_agent_id);

        app(TenantContext::class)->setTenant($tenant);

        // Agent can reply while 24h window is open
        Livewire::actingAs($agent1)
            ->test(SharedInbox::class)
            ->set('selectedConversationId', $convs[0]->id)
            ->set('replyText', 'Hello from agent!')
            ->call('sendReply');

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $convs[0]->id,
            'origin' => 'cloud_api_agent',
            'body' => 'Hello from agent!',
        ]);

        // Expire window -> free-form reply blocked
        $convs[0]->forceFill(['window_expires_at' => now()->subMinute(), 'free_entry_point_until' => null])->save();

        Livewire::actingAs($agent1)
            ->test(SharedInbox::class)
            ->set('selectedConversationId', $convs[0]->id)
            ->set('replyText', 'Should be blocked')
            ->call('sendReply');

        $this->assertDatabaseMissing('messages', ['body' => 'Should be blocked']);
    }

    public function test_chatbot_supports_interactive_buttons_conditional_http_and_ai_flow_nodes(): void
    {
        Http::fake([
            'https://api.example.com/check' => Http::response(['plan' => 'pro'], 200),
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.flow.1']]], 200),
        ]);

        [$tenant, , , $account] = $this->setupTenantWithAgents();
        app(ModuleManager::class)->setForTenant('flows_commerce', $tenant, true);
        app(ModuleManager::class)->setForTenant('ai_assistant', $tenant, true);

        app(TenantContext::class)->runFor($tenant, function () use ($account) {
            ChatbotFlow::create([
                'waba_account_id' => $account->id,
                'name' => 'Full Node Flow',
                'trigger_type' => 'keyword',
                'trigger_value' => 'start',
                'is_active' => true,
                'nodes_json' => [
                    ['id' => 'n1', 'type' => 'trigger', 'data' => []],
                    ['id' => 'n2', 'type' => 'http_api_call', 'data' => ['method' => 'GET', 'url' => 'https://api.example.com/check']],
                    ['id' => 'n3', 'type' => 'ai_rag_reply', 'data' => ['fallback_reply' => 'AI says status {{api_status}}']],
                    ['id' => 'n4', 'type' => 'interactive_buttons', 'data' => [
                        'text' => 'Pick one',
                        'buttons' => [
                            ['id' => 'b1', 'title' => 'One'],
                            ['id' => 'b2', 'title' => 'Two'],
                            ['id' => 'b3', 'title' => 'Three'],
                            ['id' => 'b4', 'title' => 'FourIgnored'],
                        ],
                    ]],
                ],
                'edges_json' => [
                    ['source' => 'n1', 'target' => 'n2'],
                    ['source' => 'n2', 'target' => 'n3'],
                    ['source' => 'n3', 'target' => 'n4'],
                ],
            ]);
        });

        app(WebhookEventProcessor::class)->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'messages' => [[
                            'id' => 'wamid.botflow.1',
                            'from' => '15558889999',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'start'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        // AI node interpolated api_status=200
        $this->assertDatabaseHas('messages', [
            'origin' => 'cloud_api_bot',
            'body' => 'AI says status 200',
        ]);

        // Interactive buttons capped at max 3
        Http::assertSent(fn (HttpRequest $req) => str_contains($req->url(), '/messages')
            && ($req['type'] ?? '') === 'interactive'
            && count($req['interactive']['action']['buttons'] ?? []) === 3);
    }

    public function test_shared_inbox_and_chatbot_routes_are_module_gated(): void
    {
        [$tenant, $agent1] = $this->setupTenantWithAgents();
        app(TenantContext::class)->setTenant($tenant);

        $this->actingAs($agent1)->get('/m/shared_inbox')->assertOk();
        $this->actingAs($agent1)->get('/m/chatbot')->assertOk();

        app(ModuleManager::class)->setForTenant('shared_inbox', $tenant, false);
        app(ModuleManager::class)->setForTenant('chatbot', $tenant, false);

        $this->actingAs($agent1)->get('/m/shared_inbox')->assertForbidden();
        $this->actingAs($agent1)->get('/m/chatbot')->assertForbidden();
    }
}
