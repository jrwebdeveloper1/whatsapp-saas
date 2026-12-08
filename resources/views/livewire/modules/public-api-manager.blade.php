<div class="space-y-6">
    <div class="border-b border-zinc-200 pb-5 dark:border-zinc-800">
        <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Public API & Outbound Webhooks</h2>
        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
            Issue scoped <code class="font-mono">sk_live_</code> API keys for <code class="font-mono">/api/v1/*</code> and subscribe to HMAC-SHA256 signed outbound webhooks.
        </p>
    </div>

    @if($newlyCreatedKey)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-xs text-emerald-900 dark:border-emerald-900/50 dark:bg-emerald-950/30 dark:text-emerald-200">
            <p class="font-semibold">Copy your new API key now — it will not be shown again:</p>
            <code class="mt-1.5 block select-all rounded bg-white/80 px-3 py-2 font-mono text-xs text-zinc-900 dark:bg-zinc-900 dark:text-zinc-100">{{ $newlyCreatedKey }}</code>
        </div>
    @endif

    <!-- API Keys -->
    <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">API Keys</h3>
        <form wire:submit="createApiKey" class="grid gap-3 sm:grid-cols-4">
            <input type="text" wire:model="keyName" placeholder="Key name (e.g. HubSpot CRM)" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
            <input type="number" wire:model="rateLimit" min="1" placeholder="Req / min" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
            <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Generate sk_live_ Key</button>
        </form>

        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse($apiKeys as $k)
                <div class="flex items-center justify-between py-2.5 text-xs">
                    <div>
                        <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $k->name }}</span>
                        <code class="ml-2 rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[11px] dark:bg-zinc-800">{{ $k->key_prefix }}...</code>
                        <span class="ml-2 text-zinc-500">{{ $k->rate_limit_per_minute }} req/min</span>
                    </div>
                    @if($k->is_active)
                        <button type="button" wire:click="revokeApiKey({{ $k->id }})" class="text-rose-600 hover:underline">Revoke</button>
                    @else
                        <span class="text-zinc-400">Revoked</span>
                    @endif
                </div>
            @empty
                <p class="py-3 text-xs text-zinc-500">No API keys created yet.</p>
            @endforelse
        </div>
    </div>

    <!-- Outbound Webhook Endpoints -->
    <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Outbound Webhook Endpoints</h3>
        <form wire:submit="createWebhookEndpoint" class="flex flex-wrap gap-3">
            <input type="url" wire:model="webhookUrl" placeholder="https://crm.example.com/webhooks/pulsewa" class="flex-1 rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
            <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Add Endpoint</button>
        </form>

        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse($endpoints as $ep)
                <div class="flex flex-col justify-between gap-2 py-2.5 text-xs sm:flex-row sm:items-center">
                    <div>
                        <code class="font-mono text-zinc-900 dark:text-zinc-100">{{ $ep->url }}</code>
                        <p class="mt-0.5 text-[11px] text-zinc-500">Events: {{ implode(', ', $ep->events_json ?? []) }}</p>
                    </div>
                    <code class="rounded bg-zinc-100 px-2 py-0.5 font-mono text-[11px] dark:bg-zinc-800">{{ $ep->secret }}</code>
                </div>
            @empty
                <p class="py-3 text-xs text-zinc-500">No webhook endpoints configured.</p>
            @endforelse
        </div>
    </div>

    <!-- Delivery Log Viewer -->
    <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <h3 class="mb-3 text-sm font-semibold text-zinc-900 dark:text-zinc-100">Webhook Delivery Log</h3>
        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse($deliveries as $del)
                <div class="flex items-center justify-between py-2.5 text-xs">
                    <div>
                        <span class="font-mono font-semibold">{{ $del->event }}</span>
                        <span class="ml-2 rounded-full px-2 py-0.5 text-[10px] {{ $del->status === 'delivered' ? 'bg-emerald-500/10 text-emerald-600' : ($del->status === 'failed' ? 'bg-rose-500/10 text-rose-600' : 'bg-amber-500/10 text-amber-600') }}">
                            {{ $del->status }} (HTTP {{ $del->http_status ?? '—' }})
                        </span>
                        <span class="ml-2 text-zinc-400">{{ $del->attempts }} attempt(s)</span>
                    </div>
                    @if($del->status !== 'delivered')
                        <button type="button" wire:click="retryDelivery({{ $del->id }})" class="rounded border border-zinc-200 px-2.5 py-1 text-[11px]">Retry</button>
                    @endif
                </div>
            @empty
                <p class="py-3 text-xs text-zinc-500">No outbound webhook deliveries yet.</p>
            @endforelse
        </div>
    </div>
</div>
