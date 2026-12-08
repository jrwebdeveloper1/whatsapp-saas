<?php

namespace Tests\Feature;

use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Jobs\ImportContactsJob;
use App\Livewire\Modules\ContactsManager;
use App\Livewire\Modules\TemplateBuilder;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\MediaCache;
use App\Models\Message;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WabaAccount;
use App\Models\WebhookLog;
use App\Models\WhatsAppTemplate;
use App\Services\Contacts\ContactComplianceService;
use App\Services\Contacts\PhoneNormalizer;
use App\Services\ModuleManager;
use App\Services\TenantContext;
use App\Services\WhatsApp\MediaCacheService;
use App\Services\WhatsApp\WebhookEventProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ContactsAndTemplatesModulesTest extends TestCase
{
    use RefreshDatabase;

    private function setupTenant(string $name = 'Acme'): array
    {
        app(ModuleManager::class)->syncSystemModules();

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
            'connection_mode' => WabaConnectionMode::TechProviderCloudApi,
            'waba_id' => 'waba-100',
            'phone_number_id' => 'phone-100',
            'access_token' => 'EAAG_TEST_TOKEN',
        ]));

        return [$tenant, $owner, $account];
    }

    public function test_csv_importer_normalizes_e164_and_merges_tags_and_attributes(): void
    {
        Storage::fake('local');
        [$tenant, , $account] = $this->setupTenant();

        $csv = "name,phone,tags,city\nAlice,(555) 123-4567,\"vip,early\",NYC\nBob,+44 7911 123456,promo,London\nInvalid,123,,\n";
        Storage::disk('local')->put('imports/test.csv', $csv);

        (new ImportContactsJob($tenant->id, 'imports/test.csv', '1', ['imported'], $account->id))
            ->handle(app(PhoneNormalizer::class), app(TenantContext::class));

        app(TenantContext::class)->runFor($tenant, function () {
            $this->assertSame(2, Contact::count());

            $alice = Contact::where('phone_e164', '+15551234567')->firstOrFail();
            $this->assertSame('Alice', $alice->name);
            $this->assertContains('vip', $alice->tags_json);
            $this->assertContains('imported', $alice->tags_json);
            $this->assertSame('NYC', $alice->attributes_json['city']);

            $bob = Contact::where('phone_e164', '+447911123456')->firstOrFail();
            $this->assertSame('447911123456', $bob->wa_id);
        });
    }

    public function test_inbound_stop_and_unsubscribe_keywords_auto_opt_out_contact(): void
    {
        [$tenant, , $account] = $this->setupTenant();

        app(WebhookEventProcessor::class)->process([
            'entry' => [[
                'id' => $account->waba_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'messages' => [[
                            'id' => 'wamid.stop.1',
                            'from' => '15557778888',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'text',
                            'text' => ['body' => 'STOP'],
                        ]],
                    ],
                ]],
            ]],
        ]);

        app(TenantContext::class)->runFor($tenant, function () {
            $contact = Contact::where('wa_id', '15557778888')->firstOrFail();
            $this->assertFalse($contact->opted_in);
            $this->assertNotNull($contact->opted_out_at);
            $this->assertNotNull($contact->last_inbound_at);
        });
    }

    public function test_dpdp_gdpr_export_and_anonymize_preserves_aggregate_message_counts(): void
    {
        [$tenant, $owner, $account] = $this->setupTenant();

        $contact = app(TenantContext::class)->runFor($tenant, function () use ($account) {
            $c = Contact::create([
                'waba_account_id' => $account->id,
                'wa_id' => '15559990000',
                'phone' => '15559990000',
                'phone_e164' => '+15559990000',
                'name' => 'John PII',
                'attributes_json' => ['email' => 'john@example.com'],
                'tags_json' => ['vip'],
            ]);

            $conv = Conversation::create([
                'waba_account_id' => $account->id,
                'contact_id' => $c->id,
                'status' => 'open',
            ]);

            Message::create([
                'waba_account_id' => $account->id,
                'conversation_id' => $conv->id,
                'contact_id' => $c->id,
                'wamid' => 'wamid.gdpr.1',
                'direction' => 'inbound',
                'origin' => 'cloud_api',
                'type' => 'text',
                'body' => 'Sensitive PII message',
                'is_billable' => true,
            ]);

            return $c;
        });

        app(TenantContext::class)->setTenant($tenant);
        $compliance = app(ContactComplianceService::class);

        $exported = $compliance->exportContactData($contact);
        $this->assertSame('+15559990000', $exported['contact']['phone_e164']);
        $this->assertSame(1, $exported['messages_count']);

        $csv = $compliance->exportAsCsv($contact);
        $this->assertStringContainsString('John PII', $csv);

        $compliance->anonymizeContact($contact, $owner);
        $contact->refresh();

        $this->assertSame('Anonymized Contact', $contact->name);
        $this->assertNull($contact->phone_e164);
        $this->assertNull($contact->attributes_json);
        $this->assertNotNull($contact->anonymized_at);
        $this->assertFalse($contact->opted_in);

        // Aggregate/billing message row is preserved, PII body scrubbed
        $msg = Message::where('contact_id', $contact->id)->firstOrFail();
        $this->assertNull($msg->body);
        $this->assertTrue($msg->is_billable);
    }

    public function test_prune_webhook_logs_command_deletes_older_than_45_days(): void
    {
        [$tenant, , $account] = $this->setupTenant();

        WebhookLog::create([
            'tenant_id' => $tenant->id,
            'waba_account_id' => $account->id,
            'event_type' => 'messages',
            'payload_json' => ['old' => true],
            'received_at' => now()->subDays(46),
        ]);

        $recent = WebhookLog::create([
            'tenant_id' => $tenant->id,
            'waba_account_id' => $account->id,
            'event_type' => 'messages',
            'payload_json' => ['recent' => true],
            'received_at' => now()->subDays(10),
        ]);

        $this->artisan('logs:prune-webhooks')->assertSuccessful();

        $this->assertSame(1, WebhookLog::count());
        $this->assertSame($recent->id, WebhookLog::first()->id);
    }

    public function test_media_cache_caches_resumable_upload_header_handle_for_25_days(): void
    {
        config(['services.meta.app_id' => 'meta-app-999']);
        [$tenant, , $account] = $this->setupTenant();

        Http::fake([
            'https://graph.facebook.com/*/meta-app-999/uploads' => Http::response(['id' => 'upload:session_1'], 200),
            'https://graph.facebook.com/*/upload:session_1' => Http::response(['h' => '4::header_handle_abc'], 200),
        ]);

        $service = app(MediaCacheService::class);
        $bytes = 'FAKE_PNG_BYTES_123';

        $first = $service->getOrUploadHeaderHandle($account, $bytes, 'image/png', 'banner.png');
        $second = $service->getOrUploadHeaderHandle($account, $bytes, 'image/png', 'banner.png');

        $this->assertSame('4::header_handle_abc', $first->header_handle);
        $this->assertSame($first->id, $second->id);
        $this->assertTrue($first->expires_at->greaterThan(now()->addDays(24)));

        // Only 1 upload session + 1 binary upload (2 HTTP calls total)
        Http::assertSentCount(2);
    }

    public function test_template_builder_submits_template_with_resumable_upload_and_buttons(): void
    {
        config(['services.meta.app_id' => 'meta-app-999']);
        [$tenant, $owner, $account] = $this->setupTenant();
        app(TenantContext::class)->setTenant($tenant);

        Http::fake([
            'https://graph.facebook.com/*/meta-app-999/uploads' => Http::response(['id' => 'upload:sess_tpl'], 200),
            'https://graph.facebook.com/*/upload:sess_tpl' => Http::response(['h' => '4::tpl_handle_xyz'], 200),
            'https://graph.facebook.com/*/waba-100/message_templates' => Http::response([
                'id' => 'meta_tpl_555',
                'status' => 'PENDING',
            ], 200),
        ]);

        $file = UploadedFile::fake()->image('promo.jpg', 600, 400);

        Livewire::actingAs($owner)
            ->test(TemplateBuilder::class)
            ->set('wabaAccountId', $account->id)
            ->set('name', 'summer_sale_2026')
            ->set('category', 'MARKETING')
            ->set('language', 'en_US')
            ->set('headerType', 'IMAGE')
            ->set('headerFile', $file)
            ->set('bodyText', 'Hi {{1}}, enjoy {{2}} off!')
            ->set('bodySamples', [1 => 'Sam', 2 => '20%'])
            ->set('footerText', 'Reply STOP to opt out')
            ->call('addButton', 'QUICK_REPLY')
            ->call('addButton', 'COPY_CODE')
            ->call('submitTemplate');

        $tpl = WhatsAppTemplate::forTenant($tenant)->where('name', 'summer_sale_2026')->firstOrFail();
        $this->assertSame('meta_tpl_555', $tpl->meta_template_id);
        $this->assertSame('PENDING', $tpl->status);

        Http::assertSent(fn (HttpRequest $req) => str_contains($req->url(), '/waba-100/message_templates')
            && $req['name'] === 'summer_sale_2026'
            && $req['components'][0]['example']['header_handle'][0] === '4::tpl_handle_xyz');
    }

    public function test_contacts_and_templates_routes_are_module_gated(): void
    {
        [$tenant, $owner] = $this->setupTenant();
        app(TenantContext::class)->setTenant($tenant);

        $this->actingAs($owner)->get('/m/contacts')->assertOk();
        $this->actingAs($owner)->get('/m/templates')->assertOk();

        app(ModuleManager::class)->setForTenant('contacts', $tenant, false);
        app(ModuleManager::class)->setForTenant('templates', $tenant, false);

        $this->actingAs($owner)->get('/m/contacts')->assertForbidden();
        $this->actingAs($owner)->get('/m/templates')->assertForbidden();
    }
}
