<?php

namespace Tests\Feature;

use App\Enums\TenantRole;
use App\Enums\WabaConnectionMode;
use App\Jobs\ExportReportJob;
use App\Livewire\SuperAdmin\RateCardManager;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\MonthlyServiceQuota;
use App\Models\PricingRate;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WabaAccount;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\MessageBillingService;
use App\Services\Billing\WalletService;
use App\Services\ModuleManager;
use App\Services\Reports\AnalyticsService;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsAndBillingModuleTest extends TestCase
{
    use RefreshDatabase;

    private function setupTenant(): array
    {
        app(ModuleManager::class)->syncSystemModules();

        $tenant = Tenant::create([
            'name' => 'Billing Corp',
            'slug' => 'billing-' . str()->random(4),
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
            'waba_id' => 'waba-bill-1',
            'phone_number_id' => 'phone-bill-1',
            'access_token' => 'EAAG_BILL_TOKEN',
        ]));

        return [$tenant, $owner, $account];
    }

    public function test_reports_analytics_service_and_csv_pdf_exports(): void
    {
        Storage::fake('local');
        [$tenant, $owner, $account] = $this->setupTenant();

        app(TenantContext::class)->runFor($tenant, function () use ($tenant, $account) {
            $contact = Contact::create(['waba_account_id' => $account->id, 'wa_id' => '15550001']);
            $conv = Conversation::create([
                'waba_account_id' => $account->id,
                'contact_id' => $contact->id,
                'status' => 'resolved',
                'created_at' => now()->subMinutes(10),
                'last_message_at' => now()->subMinutes(2),
            ]);

            Message::create([
                'waba_account_id' => $account->id,
                'conversation_id' => $conv->id,
                'contact_id' => $contact->id,
                'wamid' => 'wamid.in.1',
                'direction' => 'inbound',
                'origin' => 'cloud_api',
                'type' => 'text',
                'sent_at' => now()->subMinutes(10),
            ]);

            Message::create([
                'waba_account_id' => $account->id,
                'conversation_id' => $conv->id,
                'contact_id' => $contact->id,
                'wamid' => 'wamid.out.1',
                'direction' => 'outbound',
                'origin' => 'cloud_api_agent',
                'type' => 'text',
                'sent_at' => now()->subMinutes(8),
            ]);

            Message::create([
                'waba_account_id' => $account->id,
                'conversation_id' => $conv->id,
                'contact_id' => $contact->id,
                'wamid' => 'wamid.echo.1',
                'direction' => 'outbound',
                'origin' => 'mobile_app',
                'type' => 'text',
                'is_billable' => false,
            ]);

            $camp = Campaign::create(['waba_account_id' => $account->id, 'name' => 'R1', 'status' => 'completed']);
            CampaignMessage::create([
                'tenant_id' => $tenant->id,
                'campaign_id' => $camp->id,
                'contact_id' => $contact->id,
                'waba_account_id' => $account->id,
                'status' => 'failed',
                'error_code' => 131026,
                'error_message' => 'Undeliverable',
            ]);
        });

        $summary = app(AnalyticsService::class)->buildSummary($tenant->id, null, now()->subDay(), now()->addDay());
        $this->assertSame(1, $summary['funnel']['replied']);
        $this->assertSame(1, $summary['funnel']['failed']);
        $this->assertSame(1, $summary['channel_split']['mobile_app_free_echoes']);
        $this->assertSame(2, $summary['channel_split']['cloud_api']);
        $this->assertSame(120, $summary['sla']['avg_frt_seconds']);

        $csvPath = app()->call([new ExportReportJob($tenant->id, null, now()->format('Y-m-d'), now()->format('Y-m-d'), 'csv'), 'handle']);
        $pdfPath = app()->call([new ExportReportJob($tenant->id, null, now()->format('Y-m-d'), now()->format('Y-m-d'), 'pdf'), 'handle']);

        Storage::disk('local')->assertExists($csvPath);
        Storage::disk('local')->assertExists($pdfPath);
    }

    public function test_billing_respects_module_bypass_free_echoes_ctwa_and_1000_service_quota(): void
    {
        [$tenant, , $account] = $this->setupTenant();
        $wallet = app(WalletService::class);
        $wallet->seedBalance($tenant, 5000);

        PricingRate::create([
            'country_code' => '*',
            'category' => 'service',
            'currency' => 'USD',
            'meta_cost_cents' => 50,
            'saas_markup_cents' => 10,
            'is_active' => true,
        ]);

        [$msg, $echoMsg, $ctwaMsg] = app(TenantContext::class)->runFor($tenant, function () use ($account) {
            $contact = Contact::create(['waba_account_id' => $account->id, 'wa_id' => '15551111']);
            $conv = Conversation::create(['waba_account_id' => $account->id, 'contact_id' => $contact->id, 'status' => 'open']);
            $ctwaConv = Conversation::create([
                'waba_account_id' => $account->id,
                'contact_id' => Contact::create(['waba_account_id' => $account->id, 'wa_id' => '15552222'])->id,
                'status' => 'open',
                'free_entry_point_until' => now()->addHours(48),
            ]);

            $m = Message::create(['waba_account_id' => $account->id, 'conversation_id' => $conv->id, 'contact_id' => $contact->id, 'wamid' => 'wamid.b.1', 'direction' => 'outbound', 'origin' => 'cloud_api', 'type' => 'text', 'is_billable' => true]);
            $e = Message::create(['waba_account_id' => $account->id, 'conversation_id' => $conv->id, 'contact_id' => $contact->id, 'wamid' => 'wamid.b.2', 'direction' => 'outbound', 'origin' => 'mobile_app', 'type' => 'text', 'is_billable' => false]);
            $c = Message::create(['waba_account_id' => $account->id, 'conversation_id' => $ctwaConv->id, 'contact_id' => $ctwaConv->contact_id, 'wamid' => 'wamid.b.3', 'direction' => 'outbound', 'origin' => 'cloud_api', 'type' => 'text', 'is_billable' => true]);

            return [$m, $e, $c];
        });

        $billing = app(MessageBillingService::class);

        // 1. Disabled billing_invoicing -> bypasses
        app(ModuleManager::class)->setForTenant('billing_invoicing', $tenant, false);
        $this->assertFalse($billing->billDeliveredMessage($msg));
        $this->assertSame(5000, $wallet->getBalance($tenant));

        // 2. Enable billing_invoicing
        app(ModuleManager::class)->setForTenant('billing_invoicing', $tenant, true);

        // Mobile echo & CTWA never billed
        $this->assertFalse($billing->billDeliveredMessage($echoMsg));
        $this->assertFalse($billing->billDeliveredMessage($ctwaMsg));

        // Within 1,000 free monthly service messages -> increments quota, does not debit
        $this->assertFalse($billing->billDeliveredMessage($msg));
        $this->assertSame(5000, $wallet->getBalance($tenant));

        // Simulate 1,000 used -> next service message is billed (50 + 10 = 60 cents)
        MonthlyServiceQuota::where('waba_account_id', $account->id)->update(['free_used' => 1000]);
        $this->assertTrue($billing->billDeliveredMessage($msg));
        $this->assertSame(4940, $wallet->getBalance($tenant));
    }

    public function test_razorpay_and_stripe_webhooks_credit_wallet_and_issue_sequential_pdf_invoices(): void
    {
        config([
            'services.razorpay.webhook_secret' => 'rzp_secret_123',
            'services.stripe.webhook_secret' => 'whsec_stripe_456',
        ]);

        [$tenant] = $this->setupTenant();

        $rzpPayload = [
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_rzp_1',
                        'amount' => 10000,
                        'currency' => 'INR',
                        'notes' => ['tenant_id' => $tenant->id, 'gstin' => '29ABCDE1234F1Z5'],
                    ],
                ],
            ],
        ];
        $rzpJson = json_encode($rzpPayload);
        $rzpSig = hash_hmac('sha256', $rzpJson, 'rzp_secret_123');

        $this->call('POST', '/api/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $rzpSig,
        ], $rzpJson)->assertOk()->assertJsonPath('invoice_number', 'INV-' . now()->format('Y') . '-0001');

        $stripePayload = [
            'data' => [
                'object' => [
                    'id' => 'pi_stripe_1',
                    'amount_received' => 5000,
                    'currency' => 'usd',
                    'metadata' => ['tenant_id' => $tenant->id],
                ],
            ],
        ];
        $stripeJson = json_encode($stripePayload);
        $ts = time();
        $stripeSig = "t={$ts},v1=" . hash_hmac('sha256', "{$ts}.{$stripeJson}", 'whsec_stripe_456');

        $this->call('POST', '/api/webhooks/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $stripeSig,
        ], $stripeJson)->assertOk()->assertJsonPath('invoice_number', 'INV-' . now()->format('Y') . '-0002');

        $this->assertSame(15000, app(WalletService::class)->getBalance($tenant));

        $inv = Invoice::withoutGlobalScopes()->firstOrFail();
        $this->assertSame(1800, $inv->tax_cents); // 18% GST on 10000
        $pdfOutput = app(InvoiceService::class)->renderPdf($inv)->output();
        $this->assertStringStartsWith('%PDF-', $pdfOutput);
    }

    public function test_super_admin_rate_card_manager_and_health_check_and_module_routes(): void
    {
        [$tenant, $owner] = $this->setupTenant();
        $superAdmin = User::factory()->create(['is_super_admin' => true, 'current_tenant_id' => $tenant->id]);
        app(TenantContext::class)->setTenant($tenant);

        Livewire::actingAs($superAdmin)
            ->test(RateCardManager::class)
            ->set('countryCode', 'IN')
            ->set('category', 'marketing')
            ->set('currency', 'INR')
            ->set('metaCostCents', 78)
            ->set('saasMarkupCents', 12)
            ->call('saveRate');

        $this->assertDatabaseHas('pricing_rates', ['country_code' => 'IN', 'category' => 'marketing', 'meta_cost_cents' => 78]);

        $this->get('/up')->assertOk();
        $this->actingAs($owner)->get('/m/reports')->assertOk();
        $this->actingAs($owner)->get('/m/billing_invoicing')->assertOk();

        $this->assertFileExists(base_path('docker-compose.yml'));
        $this->assertFileExists(base_path('docker/nginx/default.conf'));
        $this->assertFileExists(base_path('docker/supervisor/horizon.conf'));
        $this->assertFileExists(base_path('docker/supervisor/reverb.conf'));
    }
}
