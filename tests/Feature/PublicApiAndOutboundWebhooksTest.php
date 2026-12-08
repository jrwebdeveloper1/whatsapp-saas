<?php

namespace Tests\Feature;

use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Jobs\DeliverTenantWebhookJob;
use App\Models\Tenant;
use App\Models\TenantApiKey;
use App\Models\TenantWebhookDelivery;
use App\Models\TenantWebhookEndpoint;
use App\Models\User;
use App\Models\WabaAccount;
use App\Models\WhatsAppTemplate;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use App\Services\Webhooks\OutboundWebhookDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PublicApiAndOutboundWebhooksTest extends TestCase
{
    use RefreshDatabase;

    private function setupTenant(): array
    {
        app(ModuleManager::class)->syncSystemModules();

        $tenant = Tenant::create([
            'name' => 'API Corp',
            'slug' => 'api-' . str()->random(4),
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
            'waba_id' => 'waba-api-1',
            'phone_number_id' => 'phone-api-1',
            'access_token' => 'EAAG_API_TOKEN',
        ]));

        app(TenantContext::class)->runFor($tenant, fn () => WhatsAppTemplate::create([
            'waba_account_id' => $account->id,
            'name' => 'order_update',
            'language' => 'en_US',
            'category' => 'UTILITY',
            'status' => 'APPROVED',
        ]));

        return [$tenant, $owner, $account];
    }

    public function test_rest_api_endpoints_with_sk_live_key_scopes_and_rate_limiting(): void
    {
        [$tenant] = $this->setupTenant();

        [$key, $plain] = TenantApiKey::issue(
            tenantId: $tenant->id,
            name: 'CRM Integration',
            scopes: ['messages:send', 'messages:read', 'templates:read', 'contacts:write'],
            rateLimitPerMinute: 3,
        );

        $this->assertStringStartsWith('sk_live_', $plain);
        $this->assertNotSame($plain, $key->token_hash);

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.api.1']]], 200),
        ]);

        // 1. Upsert contact
        $this->withToken($plain)->postJson('/api/v1/contacts/upsert', [
            'phone' => '(555) 222-3333',
            'name' => 'API Contact',
            'tags' => ['crm'],
        ])->assertOk()->assertJsonPath('data.phone_e164', '+15552223333');

        // 2. List templates
        $this->withToken($plain)->getJson('/api/v1/templates')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'order_update');

        // 3. Send template message
        $this->withToken($plain)->postJson('/api/v1/messages/send', [
            'to' => '+15552223333',
            'type' => 'template',
            'template_name' => 'order_update',
            'language' => 'en_US',
        ])->assertCreated()->assertJsonPath('wamid', 'wamid.api.1');

        // 4. Rate limit exceeded on 4th request
        $this->withToken($plain)->getJson('/api/v1/messages/wamid.api.1')
            ->assertStatus(429);

        // New key with higher limit can read message status
        [, $readPlain] = TenantApiKey::issue($tenant->id, 'Reader', ['messages:read'], 60);
        $this->withToken($readPlain)->getJson('/api/v1/messages/wamid.api.1')
            ->assertOk()
            ->assertJsonPath('data.status', 'sent');

        // Missing scope rejected with 403
        $this->withToken($readPlain)->postJson('/api/v1/contacts/upsert', ['phone' => '+15550001'])
            ->assertForbidden();
    }

    public function test_public_api_routes_are_gated_by_module(): void
    {
        [$tenant] = $this->setupTenant();
        [, $plain] = TenantApiKey::issue($tenant->id, 'CRM');

        app(ModuleManager::class)->setForTenant('public_api', $tenant, false);

        $this->withToken($plain)->getJson('/api/v1/templates')->assertForbidden();
    }

    public function test_outbound_webhooks_sign_payload_with_hmac_sha256_and_track_deliveries(): void
    {
        [$tenant] = $this->setupTenant();

        $endpoint = app(TenantContext::class)->runFor($tenant, fn () => TenantWebhookEndpoint::create([
            'url' => 'https://crm.example.com/hook',
            'secret' => 'whsec_test_secret_123',
            'events_json' => ['message.received', 'bot.handoff'],
        ]));

        Queue::fake([DeliverTenantWebhookJob::class]);
        app(OutboundWebhookDispatcher::class)->dispatch($tenant->id, 'message.received', ['wamid' => 'wamid.x']);
        Queue::assertPushed(DeliverTenantWebhookJob::class);

        $delivery = TenantWebhookDelivery::withoutGlobalScopes()->firstOrFail();

        Http::fake(['https://crm.example.com/hook' => Http::response(['ok' => true], 200)]);
        (new DeliverTenantWebhookJob($delivery->id))->handle();

        $delivery->refresh();
        $this->assertSame('delivered', $delivery->status);
        $this->assertSame(200, $delivery->http_status);

        $expectedJson = json_encode($delivery->payload_json, JSON_UNESCAPED_SLASHES);
        $expectedSig = 'sha256=' . hash_hmac('sha256', $expectedJson, 'whsec_test_secret_123');

        Http::assertSent(fn (HttpRequest $req) => $req->url() === 'https://crm.example.com/hook'
            && $req->hasHeader('X-Webhook-Signature', $expectedSig)
            && $req->hasHeader('X-Webhook-Event', 'message.received'));
    }
}
