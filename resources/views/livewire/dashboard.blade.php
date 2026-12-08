<div class="space-y-6">
    <!-- Header Banner -->
    <div class="flex flex-col justify-between gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800 sm:flex-row sm:items-center">
        <div>
            <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
                {{ $tenant?->name ?? 'Workspace' }}
            </h2>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                Tenant ID: <code class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[11px] dark:bg-zinc-800">{{ $tenant?->slug }}</code>
                · {{ $enabledCount }} of {{ $totalCount }} modules active
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a
                href="{{ route('settings.modules') }}"
                wire:navigate
                class="rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800"
            >
                Configure Modules
            </a>
        </div>
    </div>

    <!-- Key Metrics -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Active Modules</p>
            <p class="mt-2 text-2xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">{{ $enabledCount }}</p>
            <p class="mt-1 text-[11px] text-zinc-400">Out of {{ $totalCount }} platform modules</p>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Workspace Status</p>
            <div class="mt-2 flex items-center gap-2">
                <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                <span class="text-lg font-semibold capitalize text-zinc-900 dark:text-zinc-100">{{ $tenant?->status ?? 'active' }}</span>
            </div>
            <p class="mt-1 text-[11px] text-zinc-400">Strict BelongsToTenant isolation active</p>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Security Posture</p>
            <p class="mt-2 text-lg font-semibold text-zinc-900 dark:text-zinc-100">CSP · Sanctum · Audit</p>
            <p class="mt-1 text-[11px] text-zinc-400">All sensitive actions logged</p>
        </div>
    </div>

    <!-- Module-Gated UI Widgets -->
    <div>
        <h3 class="mb-3 text-xs font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Enabled Module Widgets</h3>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            @module('shared_inbox')
                <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-zinc-900 dark:text-zinc-100">Shared Team Inbox</span>
                        <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-medium text-emerald-600 dark:text-emerald-400">Live</span>
                    </div>
                    <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">Multi-agent conversation queue and SLA routing ready.</p>
                    <a href="{{ route('modules.shared_inbox') }}" wire:navigate class="mt-3 inline-block text-xs font-medium text-zinc-900 underline-offset-4 hover:underline dark:text-zinc-100">Open Inbox →</a>
                </div>
            @endmodule

            @module('campaigns')
                <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-zinc-900 dark:text-zinc-100">Broadcast Campaigns</span>
                        <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-medium text-emerald-600 dark:text-emerald-400">Active</span>
                    </div>
                    <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">Schedule and track WhatsApp template broadcasts.</p>
                    <a href="{{ route('modules.campaigns') }}" wire:navigate class="mt-3 inline-block text-xs font-medium text-zinc-900 underline-offset-4 hover:underline dark:text-zinc-100">View Campaigns →</a>
                </div>
            @endmodule

            @module('ai_assistant')
                <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-zinc-900 dark:text-zinc-100">AI Reply Assistant</span>
                        <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-medium text-emerald-600 dark:text-emerald-400">Ready</span>
                    </div>
                    <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">Context-aware agent reply drafting &amp; RAG active.</p>
                    <a href="{{ route('modules.ai_assistant') }}" wire:navigate class="mt-3 inline-block text-xs font-medium text-zinc-900 underline-offset-4 hover:underline dark:text-zinc-100">Configure AI →</a>
                </div>
            @endmodule
        </div>
    </div>

    <!-- Recent Audit Logs -->
    <div class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-zinc-200 px-5 py-3.5 dark:border-zinc-800">
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-zinc-100">Recent Tenant Audit Log</h3>
        </div>
        <div class="divide-y divide-zinc-200 dark:divide-zinc-800">
            @forelse($recentLogs as $log)
                <div class="flex items-center justify-between px-5 py-3 text-xs">
                    <div class="flex items-center gap-3">
                        <code class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[11px] text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $log->action }}</code>
                        <span class="text-zinc-600 dark:text-zinc-400">{{ $log->user?->name ?? 'System' }}</span>
                    </div>
                    <span class="text-[11px] text-zinc-400">{{ $log->created_at?->diffForHumans() }}</span>
                </div>
            @empty
                <div class="px-5 py-6 text-center text-xs text-zinc-500 dark:text-zinc-400">
                    No audit events recorded yet for this workspace.
                </div>
            @endforelse
        </div>
    </div>
</div>
