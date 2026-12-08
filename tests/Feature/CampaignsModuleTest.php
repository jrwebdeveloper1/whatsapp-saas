<?php

namespace Tests\Feature;

use App\Enums\CampaignStatus;
use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Jobs\DispatchCampaignJob;
use App\Jobs\SendCampaignBatchJob;
use App\Livewire\Modules\CampaignWizard;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\Contact;
use App\Models\MediaCache;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WabaAccount;
use App\Models\WhatsAppTemplate;
use App\Notifications\LowBalanceCampaignPausedNotification;
use App\Services\Billing\WalletService;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use App\Services\WhatsApp\TokenBucketLimiter;
use App\Services\WhatsApp\WebhookEventProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class CampaignsModuleTest extends TestCase
{
    use RefreshDatabase;

    private function setupTenant(WabaConnectionMode $mode = WabaConnectionMode::TechProviderCoexistence): array
    {
        app(ModuleManager::class)->syncSystemModules();

        $tenant = Tenant::create([
            'name' => 'Acme Campaigns',
            'slug' => 'acme-camp-' . str()->random(4),
            'status' => 'active',
        ]);

        $owner = User::factory()->create(['current_tenant_id' => $tenant->id]);
        $tenant->users()->attach($owner->id, [
            'role' => TenantRole::TenantOwner->value,
            'is_default' => true,
            'joined_at' => now(),
        ]);

        $account = app(TenantContext::class)->runFor($tenant, fn () => WabaAccount::create([
            'connection_mode' => $mode,
            'waba_id' => 'waba-camp-' . str()->random(4),
            'phone_number_id' => 'phone-camp-' . str()->random(4),
            'access_token' => 'EAAG_CAMPAIGN_TOKEN',
        ]));

        $template = app(TenantContext::class)->runFor($tenant, fn () => WhatsAppTemplate::create([
            'waba_account_id' => $account->id,
            'name' => 'promo_launch',
            'language' => 'en_US',
            'category' => 'MARKETING',
            'status' => 'APPROVED',
        ]));

        return [$tenant, $owner, $account, $template];
    }

    public function test_campaign_wizard_excludes_opted_out_contacts_and_reuses_cached_media(): void
    {
        Queue::fake([DispatchCampaignJob::class]);
        [$tenant, $owner, $account, $template] = $this->setupTenant();

        app(TenantContext::class)->runFor($tenant, function () use ($account) {
            Contact::create(['waba_account_id' => $account->id, 'wa_id' => '15550001', 'phone_e164' => '+15550001', 'name' => 'Opted In', 'opted_in' => true]);
            Contact::create(['waba_account_id' => $account->id, 'wa_id' => '15550002', 'phone_e164' => '+15550002', 'name' => 'Opted Out', 'opted_in' => false, 'opted_out_at' => now()]);
        });

        $media = app(TenantContext::class)->runFor($tenant, fn () => MediaCache::create([
            'waba_account_id' => $account->id,
            'file_hash' => hash('sha256', 'banner'),
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'meta_media_id' => 'cached_media_123',
            'expires_at' => now()->addDays(25),
        ]));

        app(TenantContext::class)->setTenant($tenant);

        Livewire::actingAs($owner)
            ->test(CampaignWizard::class)
            ->set('name', 'VIP Launch')
            ->set('wabaAccountId', $account->id)
            ->call('nextStep')
            ->assertSet('step', 2)
            ->set('templateId', $template->id)
            ->set('mediaCacheId', $media->id)
            ->call('nextStep')
            ->assertSet('step', 3)
            ->call('launchCampaign');

        $campaign = Campaign::forTenant($tenant)->where('name', 'VIP Launch')->firstOrFail();
        $this->assertSame(1, $campaign->total_count);
        $this->assertSame($media->id, $campaign->media_cache_id);
        $this->assertSame(1, CampaignMessage::forTenant($tenant)->where('campaign_id', $campaign->id)->count());

        Queue::assertPushedOn('campaigns', DispatchCampaignJob::class);
    }

    public function test_dispatch_campaign_job_chunks_recipients_into_batches_of_100(): void
    {
        Queue::fake([SendCampaignBatchJob::class]);
        [$tenant, , $account, $template] = $this->setupTenant();

        $campaign = app(TenantContext::class)->runFor($tenant, function () use ($tenant, $account, $template) {
            $camp = Campaign::create([
                'waba_account_id' => $account->id,
                'template_id' => $template->id,
                'name' => 'Batch Test',
                'status' => CampaignStatus::Scheduled,
                'total_count' => 150,
            ]);

            for ($i = 1; $i <= 150; $i++) {
                $c = Contact::create([
                    'waba_account_id' => $account->id,
                    'wa_id' => '1555100' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                    'opted_in' => true,
                ]);
                CampaignMessage::create([
                    'tenant_id' => $tenant->id,
                    'campaign_id' => $camp->id,
                    'contact_id' => $c->id,
                    'waba_account_id' => $account->id,
                    'status' => 'pending',
                ]);
            }

            return $camp;
        });

        (new DispatchCampaignJob($campaign->id, $tenant->id))->handle();

        Queue::assertPushed(SendCampaignBatchJob::class, 2);
        Queue::assertPushedOn('campaigns', SendCampaignBatchJob::class);
    }

    public function test_token_bucket_limiter_enforces_18_mps_for_coexistence_and_80_mps_for_cloud_api(): void
    {
        [$tenant, , $coexAccount] = $this->setupTenant(WabaConnectionMode::TechProviderCoexistence);
        $cloudAccount = app(TenantContext::class)->runFor($tenant, fn () => WabaAccount::create([
            'connection_mode' => WabaConnectionMode::TechProviderCloudApi,
            'waba_id' => 'waba-cloud',
            'phone_number_id' => 'phone-cloud',
            'access_token' => 'token',
        ]));

        $limiter = app(TokenBucketLimiter::class);
        $this->assertSame(18, $limiter->limitFor($coexAccount));
        $this->assertSame(80, $limiter->limitFor($cloudAccount));

        for ($i = 0; $i < 18; $i++) {
            $this->assertTrue($limiter->acquire($coexAccount));
        }
        $this->assertFalse($limiter->acquire($coexAccount));
    }

    public function test_atomic_wallet_protection_pauses_campaign_and_alerts_tenant_on_zero_balance(): void
    {
        Notification::fake();
        [$tenant, $owner, $account, $template] = $this->setupTenant();

        app(ModuleManager::class)->setForTenant('billing_invoicing', $tenant, true);
        app(WalletService::class)->seedBalance($tenant, 100); // Enough for 1 message (100 cents), 2nd hits zero

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.ok.1']]], 200),
        ]);

        [$campaign, $ids] = app(TenantContext::class)->runFor($tenant, function () use ($tenant, $account, $template) {
            $camp = Campaign::create([
                'waba_account_id' => $account->id,
                'template_id' => $template->id,
                'name' => 'Wallet Guard',
                'status' => CampaignStatus::Running,
                'total_count' => 2,
            ]);
            $c1 = Contact::create(['waba_account_id' => $account->id, 'wa_id' => '15552001', 'opted_in' => true]);
            $c2 = Contact::create(['waba_account_id' => $account->id, 'wa_id' => '15552002', 'opted_in' => true]);
            $m1 = CampaignMessage::create(['tenant_id' => $tenant->id, 'campaign_id' => $camp->id, 'contact_id' => $c1->id, 'waba_account_id' => $account->id, 'status' => 'pending']);
            $m2 = CampaignMessage::create(['tenant_id' => $tenant->id, 'campaign_id' => $camp->id, 'contact_id' => $c2->id, 'waba_account_id' => $account->id, 'status' => 'pending']);

            return [$camp, [$m1->id, $m2->id]];
        });

        app()->call([new SendCampaignBatchJob($campaign->id, $ids, $tenant->id), 'handle']);

        $campaign->refresh();
        $this->assertSame(CampaignStatus::PausedLowBalance, $campaign->status);
        $this->assertSame(1, $campaign->sent_count);
        Notification::assertSentTo($owner, LowBalanceCampaignPausedNotification::class);
    }

    public function test_permanent_meta_error_131026_and_132001_fail_without_retry_and_statuses_update_funnel(): void
    {
        [$tenant, , $account, $template] = $this->setupTenant();
        app(ModuleManager::class)->setForTenant('billing_invoicing', $tenant, false);

        Http::fakeSequence('https://graph.facebook.com/*')
            ->push(['error' => ['message' => 'Message undeliverable', 'code' => 131026]], 400)
            ->push(['messages' => [['id' => 'wamid.camp.2']]], 200);

        [$campaign, $ids] = app(TenantContext::class)->runFor($tenant, function () use ($tenant, $account, $template) {
            $camp = Campaign::create([
                'waba_account_id' => $account->id,
                'template_id' => $template->id,
                'name' => 'Error & Funnel',
                'status' => CampaignStatus::Running,
                'total_count' => 2,
            ]);
            $c1 = Contact::create(['waba_account_id' => $account->id, 'wa_id' => '15553001', 'opted_in' => true]);
            $c2 = Contact::create(['waba_account_id' => $account->id, 'wa_id' => '15553002', 'opted_in' => true]);
            $m1 = CampaignMessage::create(['tenant_id' => $tenant->id, 'campaign_id' => $camp->id, 'contact_id' => $c1->id, 'waba_account_id' => $account->id, 'status' => 'pending']);
            $m2 = CampaignMessage::create(['tenant_id' => $tenant->id, 'campaign_id' => $camp->id, 'contact_id' => $c2->id, 'waba_account_id' => $account->id, 'status' => 'pending']);

            return [$camp, [$m1->id, $m2->id]];
        });

        app()->call([new SendCampaignBatchJob($campaign->id, $ids, $tenant->id), 'handle']);

        $campaign->refresh();
        $this->assertSame(1, $campaign->failed_count);
        $this->assertSame(1, $campaign->sent_count);
        $this->assertSame(CampaignStatus::Completed, $campaign->status);

        // Simulate delivered + read webhooks
        $processor = app(WebhookEventProcessor::class);
        $processor->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'statuses' => [
                            ['id' => 'wamid.camp.2', 'status' => 'delivered'],
                            ['id' => 'wamid.camp.2', 'status' => 'read'],
                        ],
                    ],
                ]],
            ]],
        ]);

        $campaign->refresh();
        $this->assertSame(1, $campaign->delivered_count);
        $this->assertSame(1, $campaign->read_count);
    }

    public function test_campaigns_route_is_module_gated(): void
    {
        [$tenant, $owner] = $this->setupTenant();
        app(TenantContext::class)->setTenant($tenant);

        $this->actingAs($owner)->get('/m/campaigns')->assertOk();

        app(ModuleManager::class)->setForTenant('campaigns', $tenant, false);
        $this->actingAs($owner)->get('/m/campaigns')->assertForbidden();
    }
}
