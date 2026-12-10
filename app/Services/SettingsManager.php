<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SettingsManager
{
    public const CACHE_KEY = 'settings:all';

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array<string, array{value: mixed, is_secret: bool}>
     */
    public function all(): array
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return [];
            }

            return Cache::remember(self::CACHE_KEY, now()->addHours(12), function (): array {
                $map = [];
                foreach (SystemSetting::all() as $setting) {
                    $map["{$setting->group}.{$setting->key}"] = [
                        'value' => $setting->value,
                        'is_secret' => (bool) $setting->is_secret,
                    ];
                }

                return $map;
            });
        } catch (Throwable) {
            return [];
        }
    }

    public function get(string $group, string $key, mixed $default = null): mixed
    {
        $map = $this->all();
        $compound = "{$group}.{$key}";

        if (array_key_exists($compound, $map) && $map[$compound]['value'] !== null && $map[$compound]['value'] !== '') {
            return $map[$compound]['value'];
        }

        return $default;
    }

    public function hasValue(string $group, string $key, mixed $configFallback = null): bool
    {
        $val = $this->get($group, $key, $configFallback);

        return $val !== null && $val !== '';
    }

    /**
     * @param  array<string, array{value: mixed, is_secret?: bool}>  $entries
     */
    public function setMany(string $group, array $entries, ?int $userId = null): void
    {
        $updatedKeys = [];

        foreach ($entries as $key => $meta) {
            $value = $meta['value'] ?? null;
            $isSecret = (bool) ($meta['is_secret'] ?? false);

            // Never overwrite an existing secret when empty or masked placeholder is submitted
            if ($isSecret && ($value === null || $value === '' || $value === '••••••••')) {
                continue;
            }

            SystemSetting::updateOrCreate(
                ['group' => $group, 'key' => $key],
                [
                    'value' => $value === '' ? null : (string) $value,
                    'is_secret' => $isSecret,
                ]
            );

            $updatedKeys[] = $key;
        }

        $this->forgetCache();
        $this->applyRuntimeConfig();

        if ($updatedKeys !== []) {
            $this->auditLogger->log(
                action: 'system_settings.updated',
                metadata: [
                    'group' => $group,
                    'keys' => $updatedKeys,
                ],
                userId: $userId,
            );
        }
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function applyRuntimeConfig(): void
    {
        $map = $this->all();
        if ($map === []) {
            return;
        }

        $pick = fn (string $group, string $key, ?string $configPath = null) => ($map["{$group}.{$key}"]['value'] ?? null) ?: ($configPath ? config($configPath) : null);

        config([
            // Meta & Tech Provider
            'services.meta.app_id' => $pick('meta', 'app_id', 'services.meta.app_id'),
            'services.meta.app_secret' => $pick('meta', 'app_secret', 'services.meta.app_secret'),
            'services.meta.config_id' => $pick('meta', 'config_id', 'services.meta.config_id'),
            'services.meta.webhook_verify_token' => $pick('meta', 'webhook_verify_token', 'services.meta.webhook_verify_token'),
            'services.meta.graph_version' => $pick('meta', 'graph_version', 'services.meta.graph_version'),

            // Payment Gateways
            'services.razorpay.key_id' => $pick('payments', 'razorpay_key_id', 'services.razorpay.key_id'),
            'services.razorpay.key_secret' => $pick('payments', 'razorpay_key_secret', 'services.razorpay.key_secret'),
            'services.razorpay.webhook_secret' => $pick('payments', 'razorpay_webhook_secret', 'services.razorpay.webhook_secret'),
            'services.stripe.publishable_key' => $pick('payments', 'stripe_publishable_key', 'services.stripe.publishable_key'),
            'services.stripe.secret_key' => $pick('payments', 'stripe_secret_key', 'services.stripe.secret_key'),
            'services.stripe.webhook_secret' => $pick('payments', 'stripe_webhook_secret', 'services.stripe.webhook_secret'),

            // Storage (S3 / R2)
            'filesystems.media_disk' => $pick('storage', 'driver', 'filesystems.media_disk'),
            'filesystems.disks.s3.endpoint' => $pick('storage', 'endpoint', 'filesystems.disks.s3.endpoint'),
            'filesystems.disks.s3.bucket' => $pick('storage', 'bucket', 'filesystems.disks.s3.bucket'),
            'filesystems.disks.s3.region' => $pick('storage', 'region', 'filesystems.disks.s3.region'),
            'filesystems.disks.s3.key' => $pick('storage', 'access_key', 'filesystems.disks.s3.key'),
            'filesystems.disks.s3.secret' => $pick('storage', 'secret_key', 'filesystems.disks.s3.secret'),
            'filesystems.disks.r2.endpoint' => $pick('storage', 'endpoint', 'filesystems.disks.r2.endpoint'),
            'filesystems.disks.r2.bucket' => $pick('storage', 'bucket', 'filesystems.disks.r2.bucket'),
            'filesystems.disks.r2.key' => $pick('storage', 'access_key', 'filesystems.disks.r2.key'),
            'filesystems.disks.r2.secret' => $pick('storage', 'secret_key', 'filesystems.disks.r2.secret'),

            // Mail & SMTP
            'mail.mailers.smtp.host' => $pick('mail', 'host', 'mail.mailers.smtp.host'),
            'mail.mailers.smtp.port' => (int) ($pick('mail', 'port', 'mail.mailers.smtp.port') ?? 587),
            'mail.mailers.smtp.encryption' => $pick('mail', 'encryption', 'mail.mailers.smtp.encryption'),
            'mail.mailers.smtp.username' => $pick('mail', 'username', 'mail.mailers.smtp.username'),
            'mail.mailers.smtp.password' => $pick('mail', 'password', 'mail.mailers.smtp.password'),
            'mail.from.name' => $pick('mail', 'from_name', 'mail.from.name'),
            'mail.from.address' => $pick('mail', 'from_address', 'mail.from.address'),

            // Platform Branding & Tax
            'app.name' => $pick('branding', 'platform_name', 'app.name'),
            'services.branding.logo_url' => $pick('branding', 'logo_url', 'services.branding.logo_url'),
            'services.branding.favicon_url' => $pick('branding', 'favicon_url', 'services.branding.favicon_url'),
            'services.branding.support_email' => $pick('branding', 'support_email', 'services.branding.support_email'),
            'services.billing.invoice_prefix' => $pick('branding', 'invoice_prefix', 'services.billing.invoice_prefix') ?? 'INV',
            'services.billing.default_tax_percent' => (float) ($pick('branding', 'default_tax_percent', 'services.billing.default_tax_percent') ?? 18),
        ]);
    }
}
