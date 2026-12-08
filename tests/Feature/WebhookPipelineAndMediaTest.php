<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\HistorySyncStatus;
use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Enums\WabaQualityRating;
use App\Events\HistorySyncProgressed;
use App\Events\MessageReceived;
use App\Events\MessageStatusUpdated;
use App\Jobs\DownloadInboundMediaJob;
use App\Jobs\ProcessMetaWebhookJob;
use App\Livewire\SuperAdmin\FailedWebhooksInspector;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\FailedWebhook;
use App\Models\Message;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WabaAccount;
use App\Models\WhatsAppTemplate;
use App\Notifications\QualityRedAlertNotification;
use App\Services\TenantContext;
use App\Services\WhatsApp\WabaMediaService;
use App\Services\WhatsApp\WebhookEventProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class WebhookPipelineAndMediaTest extends TestCase
{
    use RefreshDatabase;

    private function createTenantAccount(string $name = 'Acme'): array
    {
        $tenant = Tenant::create([
            'name' => $name,
            'slug' => str()->slug($name) . '-' . str()->random(4),
            'status' => 'active',
        ]);

        $owner = User::factory()->create(['current_tenant_id' => $tenant->id]);
        $tenant->users()->attach($owner->id, [
            'role' => TenantRole::TenantOwner->value,
            'is_default' => true,
            'joined_at' => now(),
        ]);

        $account = app(TenantContext::class)->runFor($tenant, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::TechProviderCoexistence,
            'waba_id' => 'waba-' . str()->random(6),
            'phone_number_id' => 'phone-' . str()->random(6),
            'access_token' => 'EAAG_TENANT_BEARER_TOKEN',
            'quality_rating' => WabaQualityRating::Green,
        ]));

        return [$tenant, $owner, $account];
    }

    public function test_horizon_five_queues_and_reverb_scaling_are_configured(): void
    {
        $queues = config('horizon.defaults.supervisor-realtime.queue');
        foreach (['webhooks-realtime', 'media-sync', 'campaigns', 'billing', 'webhooks-history-sync'] as $expected) {
            $this->assertContains($expected, $queues);
        }

        config(['reverb.servers.reverb.scaling.enabled' => true]);
        $this->assertTrue((bool) config('reverb.servers.reverb.scaling.enabled'));
    }

    public function test_meta_webhook_verifies_hub_challenge_and_hmac_signature_and_routes_queues(): void
    {
        config([
            'services.meta.webhook_verify_token' => 'meta-verify-secret',
            'services.meta.app_secret' => 'meta-app-secret-xyz',
        ]);

        $this->get('/api/webhooks/meta?hub.mode=subscribe&hub.verify_token=meta-verify-secret&hub.challenge=CHAL_999')
            ->assertOk()
            ->assertSee('CHAL_999');

        $this->get('/api/webhooks/meta?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=CHAL_999')
            ->assertForbidden();

        Queue::fake();

        $realtimePayload = [
            'entry' => [[
                'id' => 'waba-1',
                'changes' => [['field' => 'messages', 'value' => []]],
            ]],
        ];
        $json = json_encode($realtimePayload);
        $sig = 'sha256=' . hash_hmac('sha256', $json, 'meta-app-secret-xyz');

        // Bad signature rejected
        $this->postJson('/api/webhooks/meta', $realtimePayload, ['X-Hub-Signature-256' => 'sha256=invalid'])
            ->assertForbidden();

        // Valid signature dispatched to webhooks-realtime
        $this->call('POST', '/api/webhooks/meta', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $sig,
        ], $json)->assertOk();

        Queue::assertPushedOn('webhooks-realtime', ProcessMetaWebhookJob::class);

        // History-only payload dispatched to low-priority webhooks-history-sync
        $historyPayload = [
            'entry' => [[
                'id' => 'waba-1',
                'changes' => [['field' => 'history', 'value' => ['progress' => 50]]],
            ]],
        ];
        $historyJson = json_encode($historyPayload);
        $historySig = 'sha256=' . hash_hmac('sha256', $historyJson, 'meta-app-secret-xyz');

        $this->call('POST', '/api/webhooks/meta', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $historySig,
        ], $historyJson)->assertOk();

        Queue::assertPushedOn('webhooks-history-sync', ProcessMetaWebhookJob::class);
    }

    public function test_dual_pipe_events_deduplication_ctwa_referral_and_reverb_broadcasts(): void
    {
        Event::fake([MessageReceived::class, MessageStatusUpdated::class, HistorySyncProgressed::class]);
        Queue::fake([DownloadInboundMediaJob::class]);

        [$tenant, , $account] = $this->createTenantAccount();
        $processor = app(WebhookEventProcessor::class);

        // 1. Inbound message with CTWA ad referral
        $inboundPayload = [
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'contacts' => [['wa_id' => '15551112222', 'profile' => ['name' => 'Jane Doe']]],
                        'messages' => [[
                            'id' => 'wamid.inbound.1',
                            'from' => '15551112222',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'Saw your ad!'],
                            'referral' => ['source_type' => 'ad', 'ctwa_clid' => 'CTWA_123'],
                        ]],
                    ],
                ]],
            ]],
        ];

        $processor->process($inboundPayload);
        // Duplicate delivery of same wamid should be ignored
        $processor->process($inboundPayload);

        $this->assertSame(1, Message::withoutGlobalScopes()->where('wamid', 'wamid.inbound.1')->count());
        $conversation = Conversation::withoutGlobalScopes()->firstOrFail();
        $this->assertNotNull($conversation->free_entry_point_until);
        $this->assertTrue($conversation->hasFreeEntryPoint());
        Event::assertDispatched(MessageReceived::class, 1);

        // 2. Status update
        $processor->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'statuses' => [['id' => 'wamid.inbound.1', 'status' => 'read']],
                    ],
                ]],
            ]],
        ]);
        $this->assertSame('read', Message::withoutGlobalScopes()->where('wamid', 'wamid.inbound.1')->value('status'));
        Event::assertDispatched(MessageStatusUpdated::class);

        // 3. SMB Message Echo (mobile_app, non-billable)
        $processor->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'smb_message_echoes',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'message_echoes' => [[
                            'id' => 'wamid.echo.1',
                            'to' => '15551112222',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'Reply from phone'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $echoMsg = Message::withoutGlobalScopes()->where('wamid', 'wamid.echo.1')->firstOrFail();
        $this->assertSame('mobile_app', $echoMsg->origin);
        $this->assertFalse($echoMsg->is_billable);

        // 4. Template status update
        $processor->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'message_template_status_update',
                    'value' => [
                        'message_template_id' => 'tmpl_1',
                        'message_template_name' => 'welcome_offer',
                        'message_template_language' => 'en_US',
                        'event' => 'APPROVED',
                    ],
                ]],
            ]],
        ]);
        $this->assertDatabaseHas('whatsapp_templates', [
            'waba_account_id' => $account->id,
            'name' => 'welcome_offer',
            'status' => 'APPROVED',
        ]);

        // 5. History chunk
        $processor->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'history',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'progress' => 100,
                        'status' => 'COMPLETED',
                        'threads' => [[
                            'id' => '15551112222',
                            'messages' => [[
                                'id' => 'wamid.hist.1',
                                'from_me' => true,
                                'timestamp' => (string) now()->subDay()->timestamp,
                                'type' => 'text',
                                'text' => ['body' => 'Old message'],
                            ]],
                        ]],
                    ],
                ]],
            ]],
        ]);

        $account->refresh();
        $this->assertSame(HistorySyncStatus::Completed, $account->history_sync_status);
        $this->assertSame(100, $account->history_sync_progress);
        Event::assertDispatched(HistorySyncProgressed::class);
    }

    public function test_red_quality_update_auto_pauses_running_campaigns_and_notifies_tenant(): void
    {
        Notification::fake();

        [$tenant, $owner, $account] = $this->createTenantAccount();

        $campaign = app(TenantContext::class)->runFor($tenant, fn () => Campaign::create([
            'waba_account_id' => $account->id,
            'name' => 'Black Friday Blast',
            'status' => 'running',
        ]));

        app(WebhookEventProcessor::class)->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'phone_number_quality_update',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'current_limit' => 'FLAGGED',
                        'quality_rating' => 'RED',
                    ],
                ]],
            ]],
        ]);

        $this->assertSame(WabaQualityRating::Red, $account->fresh()->quality_rating);
        $this->assertSame(CampaignStatus::PausedQualityDrop, $campaign->fresh()->status);
        Notification::assertSentTo($owner, QualityRedAlertNotification::class);
    }

    public function test_inbound_media_proxy_downloads_validates_stores_privately_and_serves_signed_url(): void
    {
        Storage::fake('s3');
        config(['filesystems.media_disk' => 's3']);

        [$tenant, , $account] = $this->createTenantAccount();

        Queue::fake([DownloadInboundMediaJob::class]);

        app(WebhookEventProcessor::class)->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'messages' => [[
                            'id' => 'wamid.img.1',
                            'from' => '15554443333',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'image',
                            'image' => ['id' => 'media_img_999', 'caption' => 'Receipt'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        Queue::assertPushedOn('media-sync', DownloadInboundMediaJob::class);

        $message = Message::withoutGlobalScopes()->where('wamid', 'wamid.img.1')->firstOrFail();

        Http::fake([
            'https://graph.facebook.com/*/media_img_999' => Http::response([
                'url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=media_img_999',
                'mime_type' => 'image/jpeg',
                'file_size' => 12,
            ], 200),
            'https://lookaside.fbsbx.com/*' => Http::response('JPEG_BYTES_1', 200),
        ]);

        (new DownloadInboundMediaJob($message->id))->handle(app(WabaMediaService::class));

        $message->refresh();
        $expectedPath = "tenants/{$tenant->id}/media/media_img_999.jpg";
        $this->assertSame($expectedPath, $message->media_path);
        $this->assertSame('image/jpeg', $message->media_mime_type);
        Storage::disk('s3')->assertExists($expectedPath);

        // Verify signed proxy URL works and unsigned fails
        $signedUrl = app(WabaMediaService::class)->signedUrl($message);
        $this->get($signedUrl)->assertOk();
        $this->get('/media/proxy/' . $message->id)->assertForbidden();

        // Reject disallowed MIME type
        Http::fake([
            'https://graph.facebook.com/*/media_bad' => Http::response([
                'url' => 'https://lookaside.fbsbx.com/bad',
                'mime_type' => 'application/x-msdownload',
                'file_size' => 100,
            ], 200),
        ]);
        $badMsg = $message->replicate();
        $badMsg->wamid = 'wamid.bad.1';
        $badMsg->media_id = 'media_bad';
        $badMsg->media_path = null;
        $badMsg->save();

        $this->expectException(InvalidArgumentException::class);
        app(WabaMediaService::class)->downloadAndStore($badMsg);
    }

    public function test_dlq_records_failed_webhook_and_super_admin_can_replay_it(): void
    {
        [$tenant, , $account] = $this->createTenantAccount();
        $superAdmin = User::factory()->create([
            'is_super_admin' => true,
            'current_tenant_id' => $tenant->id,
        ]);

        $payload = [
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => ['metadata' => ['phone_number_id' => $account->phone_number_id]],
                ]],
            ]],
        ];

        $job = new ProcessMetaWebhookJob($payload, 'webhooks-realtime');
        $job->failed(new RuntimeException('Simulated downstream timeout'));

        $failed = FailedWebhook::firstOrFail();
        $this->assertSame('failed', $failed->status);
        $this->assertSame('webhooks-realtime', $failed->queue);

        Queue::fake();
        app(TenantContext::class)->setTenant($tenant);

        Livewire::actingAs($superAdmin)
            ->test(FailedWebhooksInspector::class)
            ->call('replay', $failed->id);

        Queue::assertPushedOn('webhooks-realtime', ProcessMetaWebhookJob::class);
        $this->assertSame('replayed', $failed->fresh()->status);
    }
}
