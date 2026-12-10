<?php

namespace App\Livewire\SuperAdmin;

use App\Services\SettingsManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('layouts.app')]
#[Title('System Settings — Super Admin')]
class SystemSettings extends Component
{
    use WithFileUploads;

    public string $activeTab = 'meta';

    /**
     * Tracks whether a secret key is already set (without exposing its plaintext).
     *
     * @var array<string, bool>
     */
    public array $hasSecret = [];

    // Meta & Tech Provider
    public string $metaAppId = '';

    public string $metaAppSecret = '';

    public string $metaConfigId = '';

    public string $metaWebhookVerifyToken = '';

    public string $metaGraphVersion = 'v21.0';

    // Payment Gateways
    public string $razorpayKeyId = '';

    public string $razorpayKeySecret = '';

    public string $razorpayWebhookSecret = '';

    public string $stripePublishableKey = '';

    public string $stripeSecretKey = '';

    public string $stripeWebhookSecret = '';

    // Storage (S3 / R2)
    public string $storageDriver = 's3';

    public string $storageEndpoint = '';

    public string $storageBucket = '';

    public string $storageRegion = 'us-east-1';

    public string $storageAccessKey = '';

    public string $storageSecretKey = '';

    // Mail & SMTP
    public string $mailHost = '';

    public string $mailPort = '587';

    public string $mailEncryption = 'tls';

    public string $mailUsername = '';

    public string $mailPassword = '';

    public string $mailFromName = '';

    public string $mailFromAddress = '';

    public string $testEmailRecipient = '';

    // Platform Branding & Tax
    public string $platformName = '';

    public string $logoUrl = '';

    public string $faviconUrl = '';

    public $logoFile = null;

    public $faviconFile = null;

    public string $supportEmail = '';

    public string $invoicePrefix = 'INV';

    public string $defaultTaxPercent = '18';

    public function mount(SettingsManager $settings): void
    {
        $this->loadFromSettings($settings);
    }

    public function saveMeta(SettingsManager $settings): void
    {
        $this->assertSuperAdmin();

        $this->validate([
            'metaAppId' => ['nullable', 'string', 'max:128'],
            'metaConfigId' => ['nullable', 'string', 'max:128'],
            'metaGraphVersion' => ['required', 'string', 'max:16'],
        ]);

        $settings->setMany('meta', [
            'app_id' => ['value' => trim($this->metaAppId)],
            'app_secret' => ['value' => $this->metaAppSecret, 'is_secret' => true],
            'config_id' => ['value' => trim($this->metaConfigId)],
            'webhook_verify_token' => ['value' => $this->metaWebhookVerifyToken, 'is_secret' => true],
            'graph_version' => ['value' => trim($this->metaGraphVersion)],
        ], auth()->id());

        $this->reset(['metaAppSecret', 'metaWebhookVerifyToken']);
        $this->loadFromSettings($settings);
        $this->notifySaved('Meta & Tech Provider');
    }

    public function savePayments(SettingsManager $settings): void
    {
        $this->assertSuperAdmin();

        $settings->setMany('payments', [
            'razorpay_key_id' => ['value' => trim($this->razorpayKeyId)],
            'razorpay_key_secret' => ['value' => $this->razorpayKeySecret, 'is_secret' => true],
            'razorpay_webhook_secret' => ['value' => $this->razorpayWebhookSecret, 'is_secret' => true],
            'stripe_publishable_key' => ['value' => trim($this->stripePublishableKey)],
            'stripe_secret_key' => ['value' => $this->stripeSecretKey, 'is_secret' => true],
            'stripe_webhook_secret' => ['value' => $this->stripeWebhookSecret, 'is_secret' => true],
        ], auth()->id());

        $this->reset(['razorpayKeySecret', 'razorpayWebhookSecret', 'stripeSecretKey', 'stripeWebhookSecret']);
        $this->loadFromSettings($settings);
        $this->notifySaved('Payment Gateways');
    }

    public function saveStorage(SettingsManager $settings): void
    {
        $this->assertSuperAdmin();

        $this->validate([
            'storageDriver' => ['required', 'in:s3,r2,local'],
            'storageEndpoint' => ['nullable', 'string', 'max:255'],
            'storageBucket' => ['nullable', 'string', 'max:128'],
            'storageRegion' => ['nullable', 'string', 'max:64'],
        ]);

        $settings->setMany('storage', [
            'driver' => ['value' => $this->storageDriver],
            'endpoint' => ['value' => trim($this->storageEndpoint)],
            'bucket' => ['value' => trim($this->storageBucket)],
            'region' => ['value' => trim($this->storageRegion)],
            'access_key' => ['value' => trim($this->storageAccessKey)],
            'secret_key' => ['value' => $this->storageSecretKey, 'is_secret' => true],
        ], auth()->id());

        $this->reset(['storageSecretKey']);
        $this->loadFromSettings($settings);
        $this->notifySaved('Storage (S3 / R2)');
    }

    public function testBucketConnection(): void
    {
        $this->assertSuperAdmin();

        try {
            $disk = Storage::disk($this->storageDriver);
            $probe = 'healthcheck/probe-' . time() . '.txt';
            $disk->put($probe, 'ok');
            $disk->delete($probe);

            $this->dispatch('toast', ['title' => 'Bucket reachable', 'message' => "Successfully wrote and deleted probe on [{$this->storageDriver}].", 'type' => 'success']);
        } catch (Throwable $e) {
            $this->dispatch('toast', ['title' => 'Bucket test failed', 'message' => $e->getMessage(), 'type' => 'error']);
        }
    }

    public function saveMail(SettingsManager $settings): void
    {
        $this->assertSuperAdmin();

        $this->validate([
            'mailHost' => ['nullable', 'string', 'max:255'],
            'mailPort' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mailFromAddress' => ['nullable', 'email', 'max:255'],
        ]);

        $settings->setMany('mail', [
            'host' => ['value' => trim($this->mailHost)],
            'port' => ['value' => trim($this->mailPort)],
            'encryption' => ['value' => trim($this->mailEncryption)],
            'username' => ['value' => trim($this->mailUsername)],
            'password' => ['value' => $this->mailPassword, 'is_secret' => true],
            'from_name' => ['value' => trim($this->mailFromName)],
            'from_address' => ['value' => trim($this->mailFromAddress)],
        ], auth()->id());

        $this->reset(['mailPassword']);
        $this->loadFromSettings($settings);
        $this->notifySaved('Mail & SMTP');
    }

    public function sendTestEmail(): void
    {
        $this->assertSuperAdmin();
        $this->validate(['testEmailRecipient' => ['required', 'email']]);

        try {
            Mail::raw('PulseWA SMTP configuration test email.', function ($message): void {
                $message->to($this->testEmailRecipient)->subject('PulseWA Test Email');
            });

            $this->dispatch('toast', ['title' => 'Test email sent', 'message' => "Dispatched to {$this->testEmailRecipient}.", 'type' => 'success']);
        } catch (Throwable $e) {
            $this->dispatch('toast', ['title' => 'Test email failed', 'message' => $e->getMessage(), 'type' => 'error']);
        }
    }

    public function saveBranding(SettingsManager $settings): void
    {
        $this->assertSuperAdmin();

        $this->validate([
            'platformName' => ['required', 'string', 'max:120'],
            'supportEmail' => ['nullable', 'email', 'max:255'],
            'invoicePrefix' => ['required', 'string', 'max:16'],
            'defaultTaxPercent' => ['required', 'numeric', 'min:0', 'max:100'],
            'logoFile' => ['nullable', 'image', 'max:2048'],
            'faviconFile' => ['nullable', 'file', 'max:1024'],
        ]);

        if ($this->logoFile) {
            $path = $this->logoFile->store('branding', 'public');
            $this->logoUrl = Storage::disk('public')->url($path);
        }

        if ($this->faviconFile) {
            $path = $this->faviconFile->store('branding', 'public');
            $this->faviconUrl = Storage::disk('public')->url($path);
        }

        $settings->setMany('branding', [
            'platform_name' => ['value' => trim($this->platformName)],
            'logo_url' => ['value' => trim($this->logoUrl)],
            'favicon_url' => ['value' => trim($this->faviconUrl)],
            'support_email' => ['value' => trim($this->supportEmail)],
            'invoice_prefix' => ['value' => strtoupper(trim($this->invoicePrefix))],
            'default_tax_percent' => ['value' => trim($this->defaultTaxPercent)],
        ], auth()->id());

        $this->reset(['logoFile', 'faviconFile']);
        $this->loadFromSettings($settings);
        $this->notifySaved('Platform Branding & Tax');
    }

    public function render()
    {
        return view('livewire.super-admin.system-settings', [
            'masterWebhookUrl' => route('webhooks.meta.ingest'),
        ])->layoutData(['header' => 'Super Admin · System Settings']);
    }

    private function loadFromSettings(SettingsManager $settings): void
    {
        $this->metaAppId = (string) $settings->get('meta', 'app_id', config('services.meta.app_id', ''));
        $this->metaConfigId = (string) $settings->get('meta', 'config_id', config('services.meta.config_id', ''));
        $this->metaGraphVersion = (string) $settings->get('meta', 'graph_version', config('services.meta.graph_version', 'v21.0'));

        $this->razorpayKeyId = (string) $settings->get('payments', 'razorpay_key_id', config('services.razorpay.key_id', ''));
        $this->stripePublishableKey = (string) $settings->get('payments', 'stripe_publishable_key', config('services.stripe.publishable_key', ''));

        $this->storageDriver = (string) $settings->get('storage', 'driver', config('filesystems.media_disk', 's3'));
        $this->storageEndpoint = (string) $settings->get('storage', 'endpoint', config('filesystems.disks.s3.endpoint', ''));
        $this->storageBucket = (string) $settings->get('storage', 'bucket', config('filesystems.disks.s3.bucket', ''));
        $this->storageRegion = (string) $settings->get('storage', 'region', config('filesystems.disks.s3.region', 'us-east-1'));
        $this->storageAccessKey = (string) $settings->get('storage', 'access_key', config('filesystems.disks.s3.key', ''));

        $this->mailHost = (string) $settings->get('mail', 'host', config('mail.mailers.smtp.host', ''));
        $this->mailPort = (string) $settings->get('mail', 'port', config('mail.mailers.smtp.port', '587'));
        $this->mailEncryption = (string) $settings->get('mail', 'encryption', config('mail.mailers.smtp.encryption', 'tls'));
        $this->mailUsername = (string) $settings->get('mail', 'username', config('mail.mailers.smtp.username', ''));
        $this->mailFromName = (string) $settings->get('mail', 'from_name', config('mail.from.name', ''));
        $this->mailFromAddress = (string) $settings->get('mail', 'from_address', config('mail.from.address', ''));

        $this->platformName = (string) $settings->get('branding', 'platform_name', config('app.name', 'PulseWA'));
        $this->logoUrl = (string) $settings->get('branding', 'logo_url', config('services.branding.logo_url', ''));
        $this->faviconUrl = (string) $settings->get('branding', 'favicon_url', config('services.branding.favicon_url', ''));
        $this->supportEmail = (string) $settings->get('branding', 'support_email', config('services.branding.support_email', ''));
        $this->invoicePrefix = (string) $settings->get('branding', 'invoice_prefix', config('services.billing.invoice_prefix', 'INV'));
        $this->defaultTaxPercent = (string) $settings->get('branding', 'default_tax_percent', config('services.billing.default_tax_percent', '18'));

        $this->hasSecret = [
            'meta.app_secret' => $settings->hasValue('meta', 'app_secret', config('services.meta.app_secret')),
            'meta.webhook_verify_token' => $settings->hasValue('meta', 'webhook_verify_token', config('services.meta.webhook_verify_token')),
            'payments.razorpay_key_secret' => $settings->hasValue('payments', 'razorpay_key_secret', config('services.razorpay.key_secret')),
            'payments.razorpay_webhook_secret' => $settings->hasValue('payments', 'razorpay_webhook_secret', config('services.razorpay.webhook_secret')),
            'payments.stripe_secret_key' => $settings->hasValue('payments', 'stripe_secret_key', config('services.stripe.secret_key')),
            'payments.stripe_webhook_secret' => $settings->hasValue('payments', 'stripe_webhook_secret', config('services.stripe.webhook_secret')),
            'storage.secret_key' => $settings->hasValue('storage', 'secret_key', config('filesystems.disks.s3.secret')),
            'mail.password' => $settings->hasValue('mail', 'password', config('mail.mailers.smtp.password')),
        ];
    }

    private function assertSuperAdmin(): void
    {
        if (! auth()->user()?->isSuperAdmin()) {
            abort(403);
        }
    }

    private function notifySaved(string $section): void
    {
        $this->dispatch('toast', [
            'title' => 'Settings saved',
            'message' => "{$section} updated in encrypted store and Redis cache refreshed.",
            'type' => 'success',
        ]);
    }
}
