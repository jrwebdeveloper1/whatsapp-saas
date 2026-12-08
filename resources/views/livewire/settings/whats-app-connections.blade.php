<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800 sm:flex-row sm:items-center">
        <div>
            <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">WhatsApp Connections</h2>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                Connect WhatsApp Business numbers via Tech Provider (Embedded Signup v4 + Coexistence) or Direct Meta Cloud API. All tokens are stored encrypted per tenant.
            </p>
        </div>
    </div>

    <!-- Connected WABA Accounts -->
    <div class="space-y-3">
        <h3 class="text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Connected Numbers</h3>

        @forelse($accounts as $account)
            @php
                $daysSinceEcho = $account->daysSinceLastEcho();
                $isStaleWarning = $account->isCoexistence() && $daysSinceEcho !== null && $daysSinceEcho >= 10;
            @endphp
            <div wire:key="waba-{{ $account->id }}" class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                    <div class="space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ $account->display_phone ?? 'Phone #' . $account->phone_number_id }}
                            </span>
                            <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-[11px] font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                                {{ $account->connection_mode->label() }}
                            </span>
                            @if($account->quality_rating)
                                @php
                                    $qualityClasses = match($account->quality_rating->value) {
                                        'GREEN' => 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
                                        'YELLOW' => 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
                                        'RED' => 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
                                    };
                                @endphp
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $qualityClasses }}">
                                    Quality: {{ $account->quality_rating->value }}
                                </span>
                            @endif
                            @if($account->messaging_tier)
                                <span class="rounded-full border border-zinc-200 px-2 py-0.5 text-[11px] text-zinc-600 dark:border-zinc-700 dark:text-zinc-400">
                                    {{ $account->messaging_tier }}
                                </span>
                            @endif
                            <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $account->is_active ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-zinc-200 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400' }}">
                                {{ $account->is_active ? 'Active' : 'Paused' }}
                            </span>
                        </div>

                        <div class="flex flex-wrap gap-x-4 gap-y-1 font-mono text-[11px] text-zinc-500 dark:text-zinc-400">
                            <span>WABA: {{ $account->waba_id }}</span>
                            <span>Phone ID: {{ $account->phone_number_id }}</span>
                        </div>
                    </div>

                    @if($canManage)
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                wire:click="testConnection({{ $account->id }})"
                                wire:loading.attr="disabled"
                                class="rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700"
                            >
                                Test Connection
                            </button>

                            @if($account->isCoexistence())
                                <button
                                    type="button"
                                    wire:click="graduateAccount({{ $account->id }})"
                                    wire:confirm="Graduate to Full Cloud API? All synced contacts, templates, and chat history will be preserved, and you will no longer need to keep the WhatsApp Business mobile app linked."
                                    class="rounded-lg bg-zinc-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-200"
                                >
                                    Graduate to Full Cloud API
                                </button>
                            @endif

                            <button
                                type="button"
                                wire:click="toggleActive({{ $account->id }})"
                                class="rounded-lg border border-zinc-200 px-3 py-1.5 text-xs font-medium text-zinc-600 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-400 dark:hover:bg-zinc-800"
                            >
                                {{ $account->is_active ? 'Pause' : 'Activate' }}
                            </button>
                        </div>
                    @endif
                </div>

                @if($account->isCoexistence())
                    <div class="mt-4 grid gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-3.5 dark:border-zinc-800 dark:bg-zinc-950/60 sm:grid-cols-2">
                        <div>
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-medium text-zinc-700 dark:text-zinc-300">History & State Sync</span>
                                <span class="font-mono text-[11px] text-zinc-500">
                                    {{ ucfirst($account->history_sync_status?->value ?? 'pending') }} ({{ $account->history_sync_progress }}%)
                                </span>
                            </div>
                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800">
                                <div class="h-full rounded-full bg-emerald-500 transition-all" style="width: {{ $account->history_sync_progress }}%"></div>
                            </div>
                        </div>

                        <div class="flex flex-col justify-center text-xs">
                            <span class="font-medium text-zinc-700 dark:text-zinc-300">14-Day Coexistence Heartbeat</span>
                            <span class="mt-0.5 text-[11px] {{ $isStaleWarning ? 'font-medium text-amber-600 dark:text-amber-400' : 'text-zinc-500 dark:text-zinc-400' }}">
                                Last app echo: {{ $account->last_app_echo_at ? $account->last_app_echo_at->diffForHumans() : 'Never' }}
                                @if($isStaleWarning)
                                    · Day {{ $daysSinceEcho }} warning (expires at Day 14)
                                @endif
                            </span>
                        </div>
                    </div>
                @endif

                <div class="mt-3 flex flex-col gap-2 border-t border-zinc-100 pt-3 text-[11px] text-zinc-500 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                    <div class="truncate">
                        <span class="font-medium text-zinc-700 dark:text-zinc-300">Webhook URL:</span>
                        <code class="ml-1 rounded bg-zinc-100 px-1.5 py-0.5 font-mono dark:bg-zinc-800">{{ $account->webhookUrl() }}</code>
                    </div>
                    <div class="truncate">
                        <span class="font-medium text-zinc-700 dark:text-zinc-300">Verify Token:</span>
                        <code class="ml-1 rounded bg-zinc-100 px-1.5 py-0.5 font-mono dark:bg-zinc-800">{{ $account->webhook_verify_token }}</code>
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-400">
                No WhatsApp Business numbers connected yet. Choose a setup mode below to connect your first number.
            </div>
        @endforelse
    </div>

    <!-- Setup Wizard -->
    @if($canManage)
        <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex border-b border-zinc-200 dark:border-zinc-800">
                <button
                    type="button"
                    wire:click="$set('activeTab', 'embedded')"
                    class="flex-1 px-4 py-3 text-xs font-medium transition-colors {{ $activeTab === 'embedded' ? 'border-b-2 border-zinc-900 bg-zinc-50 text-zinc-900 dark:border-zinc-100 dark:bg-zinc-800/50 dark:text-white' : 'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-200' }}"
                >
                    Mode B · Tech Provider (Embedded Signup v4 + Coexistence)
                </button>
                <button
                    type="button"
                    wire:click="$set('activeTab', 'direct')"
                    class="flex-1 px-4 py-3 text-xs font-medium transition-colors {{ $activeTab === 'direct' ? 'border-b-2 border-zinc-900 bg-zinc-50 text-zinc-900 dark:border-zinc-100 dark:bg-zinc-800/50 dark:text-white' : 'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-200' }}"
                >
                    Mode A · Direct Meta Cloud API (BYO Credentials)
                </button>
            </div>

            <div class="p-6">
                @if($activeTab === 'embedded')
                    @if(! $coexistenceEnabled)
                        <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-xs text-amber-800 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-300">
                            <p class="font-semibold">Coexistence Module Required</p>
                            <p class="mt-1">
                                Tech Provider Embedded Signup v4 + Coexistence is gated by the <code class="font-mono">coexistence</code> module.
                                Enable it in <a href="{{ route('settings.modules') }}" wire:navigate class="underline">Tenant Modules</a> or use Direct Meta Cloud API.
                            </p>
                        </div>
                    @else
                        <div
                            x-data="{
                                loading: false,
                                sdkReady: false,
                                wabaId: null,
                                phoneNumberId: null,
                                isCoexistence: false,
                                errorMsg: null,
                                initSdk() {
                                    if (! @js($metaAppId)) return;
                                    window.addEventListener('message', (event) => {
                                        if (event.origin !== 'https://www.facebook.com' && event.origin !== 'https://web.facebook.com') return;
                                        try {
                                            const data = typeof event.data === 'string' ? JSON.parse(event.data) : event.data;
                                            if (data?.type === 'WA_EMBEDDED_SIGNUP') {
                                                if (data.event === 'FINISH' || data.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING') {
                                                    this.wabaId = data.data?.waba_id ?? null;
                                                    this.phoneNumberId = data.data?.phone_number_id ?? null;
                                                    this.isCoexistence = data.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING' || Boolean(data.data?.is_coexistence);
                                                }
                                            }
                                        } catch (e) {}
                                    });

                                    if (window.FB) {
                                        this.sdkReady = true;
                                        return;
                                    }

                                    window.fbAsyncInit = () => {
                                        FB.init({
                                            appId: @js($metaAppId),
                                            autoLogAppEvents: true,
                                            xfbml: true,
                                            version: @js($metaGraphVersion)
                                        });
                                        this.sdkReady = true;
                                    };

                                    const script = document.createElement('script');
                                    script.async = true;
                                    script.defer = true;
                                    script.crossOrigin = 'anonymous';
                                    script.src = 'https://connect.facebook.net/en_US/sdk.js';
                                    document.body.appendChild(script);
                                },
                                launchEmbeddedSignup() {
                                    this.errorMsg = null;
                                    if (! window.FB) {
                                        this.errorMsg = 'Facebook JS SDK is not loaded. Verify META_APP_ID and META_EMBEDDED_SIGNUP_CONFIG_ID.';
                                        return;
                                    }
                                    this.loading = true;
                                    FB.login((response) => {
                                        if (response.authResponse?.code && this.wabaId && this.phoneNumberId) {
                                            $wire.completeEmbeddedSignup(
                                                response.authResponse.code,
                                                this.wabaId,
                                                this.phoneNumberId,
                                                this.isCoexistence
                                            ).finally(() => { this.loading = false; });
                                        } else {
                                            this.loading = false;
                                            this.errorMsg = 'Embedded Signup was cancelled or did not return WABA session info.';
                                        }
                                    }, {
                                        config_id: @js($metaConfigId),
                                        response_type: 'code',
                                        override_default_response_type: true,
                                        extras: {
                                            setup: {},
                                            featureType: 'whatsapp_business_app_onboarding',
                                            sessionInfoVersion: '3'
                                        }
                                    });
                                }
                            }"
                            x-init="initSdk()"
                            class="space-y-4"
                        >
                            <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-800 dark:bg-zinc-950/60">
                                <h4 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Meta Embedded Signup v4</h4>
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                    Connect a new Cloud API number or onboard an existing WhatsApp Business App number in Coexistence mode.
                                    Upon authorization, PulseWA exchanges the auth code for a business token, subscribes webhooks, and automatically triggers
                                    <code class="font-mono">smb_app_state_sync</code> and <code class="font-mono">history</code> sync when Coexistence is detected.
                                </p>
                            </div>

                            <template x-if="errorMsg">
                                <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs text-rose-700 dark:border-rose-900/50 dark:bg-rose-950/30 dark:text-rose-300" x-text="errorMsg"></div>
                            </template>

                            <div class="flex items-center gap-3">
                                <button
                                    type="button"
                                    @click="launchEmbeddedSignup()"
                                    :disabled="loading"
                                    class="inline-flex items-center gap-2 rounded-lg bg-[#1877F2] px-4 py-2 text-xs font-semibold text-white hover:bg-[#166FE5] disabled:opacity-50"
                                >
                                    <span x-show="!loading">Connect with Facebook</span>
                                    <span x-show="loading">Connecting...</span>
                                </button>
                                @if(empty($metaAppId) || empty($metaConfigId))
                                    <span class="text-[11px] text-amber-600 dark:text-amber-400">
                                        Configure <code class="font-mono">META_APP_ID</code> and <code class="font-mono">META_EMBEDDED_SIGNUP_CONFIG_ID</code> in <code class="font-mono">.env</code>.
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endif
                @else
                    <!-- Mode A: Direct Cloud API 3-step Wizard -->
                    <div class="space-y-5">
                        <div class="flex items-center gap-3 text-xs">
                            <span class="rounded-full px-2.5 py-0.5 font-medium {{ $directWizardStep >= 1 ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'bg-zinc-100 text-zinc-500' }}">1. Credentials</span>
                            <span class="text-zinc-300 dark:text-zinc-700">→</span>
                            <span class="rounded-full px-2.5 py-0.5 font-medium {{ $directWizardStep >= 2 ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800' }}">2. Webhook Setup</span>
                            <span class="text-zinc-300 dark:text-zinc-700">→</span>
                            <span class="rounded-full px-2.5 py-0.5 font-medium {{ $directWizardStep >= 3 ? 'bg-emerald-600 text-white' : 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800' }}">3. Test Connection</span>
                        </div>

                        @if($directWizardStep === 1)
                            <form wire:submit="saveDirectConnection" class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">WhatsApp Business Account ID (WABA ID)</label>
                                    <input type="text" wire:model="wabaId" placeholder="e.g. 102938475610293" class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs text-zinc-900 focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                                    @error('wabaId') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Phone Number ID</label>
                                    <input type="text" wire:model="phoneNumberId" placeholder="e.g. 109283746501928" class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs text-zinc-900 focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                                    @error('phoneNumberId') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Permanent System User Access Token</label>
                                    <input type="password" wire:model="accessToken" placeholder="EAAG..." class="mt-1 w-full rounded-lg border border-zinc-200 bg-white px-3 py-2 font-mono text-xs text-zinc-900 focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                                    @error('accessToken') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
                                </div>

                                <div class="sm:col-span-2">
                                    <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-200">
                                        Save Encrypted Credentials & Continue
                                    </button>
                                </div>
                            </form>
                        @elseif($directWizardStep === 2 && $wizardAccount)
                            <div class="space-y-4">
                                <p class="text-xs text-zinc-600 dark:text-zinc-400">
                                    Copy your unique Webhook URL and Verify Token into Meta App Dashboard → WhatsApp → Configuration.
                                </p>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-800 dark:bg-zinc-950">
                                        <span class="text-[11px] font-medium text-zinc-500">Callback URL</span>
                                        <code class="mt-1 block break-all font-mono text-xs text-zinc-900 dark:text-zinc-100">{{ $wizardAccount->webhookUrl() }}</code>
                                    </div>
                                    <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-800 dark:bg-zinc-950">
                                        <span class="text-[11px] font-medium text-zinc-500">Verify Token</span>
                                        <code class="mt-1 block break-all font-mono text-xs text-zinc-900 dark:text-zinc-100">{{ $wizardAccount->webhook_verify_token }}</code>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button type="button" wire:click="testConnection({{ $wizardAccount->id }})" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900">
                                        Run Test Connection
                                    </button>
                                    <button type="button" wire:click="advanceToTestStep" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                                        Skip to Step 3
                                    </button>
                                </div>
                            </div>
                        @elseif($directWizardStep === 3 && $wizardAccount)
                            <div class="space-y-4">
                                @if($lastTestStatus === 'success')
                                    <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs text-emerald-800 dark:border-emerald-900/50 dark:bg-emerald-950/30 dark:text-emerald-300">
                                        {{ $lastTestMessage }}
                                    </div>
                                @elseif($lastTestStatus === 'error')
                                    <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-700 dark:border-rose-900/50 dark:bg-rose-950/30 dark:text-rose-300">
                                        {{ $lastTestMessage }}
                                    </div>
                                @endif

                                <div class="flex items-center gap-2">
                                    <button type="button" wire:click="testConnection({{ $wizardAccount->id }})" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900">
                                        Re-run Test Connection
                                    </button>
                                    <button type="button" wire:click="resetDirectWizard" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                                        Connect Another Number
                                    </button>
                                </div>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
