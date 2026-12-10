<div class="space-y-6">
    <div class="border-b border-zinc-200 pb-5 dark:border-zinc-800">
        <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">System Settings</h2>
        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
            Manage encrypted platform credentials and branding from the browser with automatic <code class="font-mono">.env</code> fallback and instant Redis cache refresh.
        </p>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap gap-1 rounded-xl border border-zinc-200 bg-white p-1.5 dark:border-zinc-800 dark:bg-zinc-900">
        @foreach([
            'meta' => 'Meta & Tech Provider',
            'payments' => 'Payment Gateways',
            'storage' => 'Storage (S3 / R2)',
            'mail' => 'Mail & SMTP',
            'branding' => 'Platform Branding & Tax',
        ] as $tKey => $tLabel)
            <button
                type="button"
                wire:click="$set('activeTab', '{{ $tKey }}')"
                class="rounded-lg px-3 py-1.5 text-xs font-medium transition-colors {{ $activeTab === $tKey ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-800' }}"
            >
                {{ $tLabel }}
            </button>
        @endforeach
    </div>

    <div class="rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
        @if($activeTab === 'meta')
            <form wire:submit="saveMeta" class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2 rounded-lg border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-800 dark:bg-zinc-950">
                    <span class="block text-[11px] font-medium text-zinc-500">Master Webhook URL (Read-Only)</span>
                    <code class="mt-1 block select-all break-all font-mono text-xs text-zinc-900 dark:text-zinc-100">{{ $masterWebhookUrl }}</code>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Meta App ID</label>
                    <input type="text" wire:model="metaAppId" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Meta App Secret</label>
                    <input type="password" wire:model="metaAppSecret" placeholder="{{ ($hasSecret['meta.app_secret'] ?? false) ? '•••••••• (unchanged)' : 'Enter secret...' }}" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Embedded Signup Config ID</label>
                    <input type="text" wire:model="metaConfigId" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Webhook Verify Token</label>
                    <input type="password" wire:model="metaWebhookVerifyToken" placeholder="{{ ($hasSecret['meta.webhook_verify_token'] ?? false) ? '•••••••• (unchanged)' : 'Enter verify token...' }}" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Graph API Version</label>
                    <input type="text" wire:model="metaGraphVersion" placeholder="v21.0" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Save Meta Settings</button>
                </div>
            </form>
        @elseif($activeTab === 'payments')
            <form wire:submit="savePayments" class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="block text-xs font-medium">Razorpay Key ID</label>
                    <input type="text" wire:model="razorpayKeyId" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Razorpay Key Secret</label>
                    <input type="password" wire:model="razorpayKeySecret" placeholder="{{ ($hasSecret['payments.razorpay_key_secret'] ?? false) ? '••••••••' : '' }}" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Razorpay Webhook Secret</label>
                    <input type="password" wire:model="razorpayWebhookSecret" placeholder="{{ ($hasSecret['payments.razorpay_webhook_secret'] ?? false) ? '••••••••' : '' }}" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Stripe Publishable Key</label>
                    <input type="text" wire:model="stripePublishableKey" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Stripe Secret Key</label>
                    <input type="password" wire:model="stripeSecretKey" placeholder="{{ ($hasSecret['payments.stripe_secret_key'] ?? false) ? '••••••••' : '' }}" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Stripe Webhook Secret</label>
                    <input type="password" wire:model="stripeWebhookSecret" placeholder="{{ ($hasSecret['payments.stripe_webhook_secret'] ?? false) ? '••••••••' : '' }}" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div class="sm:col-span-3">
                    <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Save Payment Gateways</button>
                </div>
            </form>
        @elseif($activeTab === 'storage')
            <form wire:submit="saveStorage" class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium">Driver</label>
                    <select wire:model="storageDriver" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                        <option value="s3">AWS S3</option>
                        <option value="r2">Cloudflare R2</option>
                        <option value="local">Local Private Disk</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium">Endpoint URL</label>
                    <input type="text" wire:model="storageEndpoint" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Bucket</label>
                    <input type="text" wire:model="storageBucket" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Region</label>
                    <input type="text" wire:model="storageRegion" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Access Key</label>
                    <input type="text" wire:model="storageAccessKey" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Secret Key</label>
                    <input type="password" wire:model="storageSecretKey" placeholder="{{ ($hasSecret['storage.secret_key'] ?? false) ? '••••••••' : '' }}" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div class="flex items-center gap-2 sm:col-span-2">
                    <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Save Storage Settings</button>
                    <button type="button" wire:click="testBucketConnection" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs font-medium dark:border-zinc-700">Test Bucket Connection</button>
                </div>
            </form>
        @elseif($activeTab === 'mail')
            <form wire:submit="saveMail" class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="block text-xs font-medium">SMTP Host</label>
                    <input type="text" wire:model="mailHost" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">SMTP Port</label>
                    <input type="text" wire:model="mailPort" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Encryption</label>
                    <input type="text" wire:model="mailEncryption" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Username</label>
                    <input type="text" wire:model="mailUsername" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Password</label>
                    <input type="password" wire:model="mailPassword" placeholder="{{ ($hasSecret['mail.password'] ?? false) ? '••••••••' : '' }}" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">From Name</label>
                    <input type="text" wire:model="mailFromName" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">From Address</label>
                    <input type="email" wire:model="mailFromAddress" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div class="sm:col-span-2 flex items-end gap-2">
                    <input type="email" wire:model="testEmailRecipient" placeholder="test@recipient.com" class="flex-1 rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                    <button type="button" wire:click="sendTestEmail" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs font-medium dark:border-zinc-700">Send Test Email</button>
                </div>
                <div class="sm:col-span-3">
                    <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Save Mail Settings</button>
                </div>
            </form>
        @else
            <form wire:submit="saveBranding" class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium">Platform Name</label>
                    <input type="text" wire:model="platformName" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Support Email</label>
                    <input type="email" wire:model="supportEmail" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Logo Upload</label>
                    <input type="file" wire:model="logoFile" class="mt-1 block w-full text-xs text-zinc-500">
                </div>
                <div>
                    <label class="block text-xs font-medium">Favicon Upload</label>
                    <input type="file" wire:model="faviconFile" class="mt-1 block w-full text-xs text-zinc-500">
                </div>
                <div>
                    <label class="block text-xs font-medium">Invoice Prefix</label>
                    <input type="text" wire:model="invoicePrefix" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div>
                    <label class="block text-xs font-medium">Default GST / Tax %</label>
                    <input type="number" step="0.01" wire:model="defaultTaxPercent" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Save Branding & Tax</button>
                </div>
            </form>
        @endif
    </div>
</div>
