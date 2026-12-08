<div class="space-y-8">
    <!-- Global Kill-Switches -->
    <section class="space-y-4">
        <div class="flex flex-col justify-between gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800 sm:flex-row sm:items-center">
            <div>
                <div class="flex items-center gap-2">
                    <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Global Platform Modules</h2>
                    <span class="rounded-full bg-zinc-900 px-2 py-0.5 text-[10px] font-medium text-white dark:bg-zinc-100 dark:text-zinc-900">Super Admin</span>
                </div>
                <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                    Master switches across every tenant. Disabling a module globally immediately blocks it for all workspaces.
                </p>
            </div>
            <input
                type="search"
                wire:model.live.debounce.200ms="search"
                placeholder="Filter modules..."
                class="w-56 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-400 focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-100"
            >
        </div>

        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            @foreach($systemModules as $module)
                <div wire:key="global-mod-{{ $module['key'] }}" class="flex items-center justify-between gap-4 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $module['name'] }}</span>
                            <code class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[10px] text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">{{ $module['key'] }}</code>
                        </div>
                        <p class="mt-1 truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $module['description'] }}</p>
                    </div>

                    <button
                        type="button"
                        role="switch"
                        aria-checked="{{ $module['is_globally_enabled'] ? 'true' : 'false' }}"
                        wire:click="toggleGlobal('{{ $module['key'] }}')"
                        class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-150 focus:outline-none {{ $module['is_globally_enabled'] ? 'bg-zinc-900 dark:bg-emerald-500' : 'bg-zinc-200 dark:bg-zinc-700' }}"
                    >
                        <span class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow-xs transition duration-150 {{ $module['is_globally_enabled'] ? 'translate-x-4' : 'translate-x-0' }}"></span>
                    </button>
                </div>
            @endforeach
        </div>
    </section>

    <!-- Per-Tenant Override Inspector -->
    <section class="space-y-4">
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
            <div>
                <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Per-Tenant Module Inspector</h3>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">Inspect and override module availability for a specific tenant.</p>
            </div>
            <select
                wire:model.live="selectedTenantId"
                class="rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs text-zinc-800 focus:border-zinc-400 focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200"
            >
                @foreach($tenants as $t)
                    <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->slug }})</option>
                @endforeach
            </select>
        </div>

        @if($selectedTenant)
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($tenantModules as $tm)
                    <div wire:key="sa-tenant-{{ $selectedTenant->id }}-{{ $tm['key'] }}" class="flex items-center justify-between rounded-lg border border-zinc-200 bg-white px-3.5 py-2.5 dark:border-zinc-800 dark:bg-zinc-900">
                        <div class="min-w-0 pr-2">
                            <p class="truncate text-xs font-medium text-zinc-900 dark:text-zinc-100">{{ $tm['name'] }}</p>
                            <p class="text-[10px] text-zinc-400">{{ $tm['is_globally_enabled'] ? ($tm['tenant_enabled'] ? 'Enabled' : 'Disabled for tenant') : 'Globally off' }}</p>
                        </div>
                        <button
                            type="button"
                            role="switch"
                            aria-checked="{{ $tm['effective_enabled'] ? 'true' : 'false' }}"
                            wire:click="toggleForSelectedTenant('{{ $tm['key'] }}')"
                            @disabled(! $tm['is_globally_enabled'])
                            class="relative inline-flex h-4 w-7 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-150 disabled:cursor-not-allowed disabled:opacity-40 {{ $tm['effective_enabled'] ? 'bg-zinc-900 dark:bg-emerald-500' : 'bg-zinc-200 dark:bg-zinc-700' }}"
                        >
                            <span class="pointer-events-none inline-block h-3 w-3 transform rounded-full bg-white transition duration-150 {{ $tm['effective_enabled'] ? 'translate-x-3' : 'translate-x-0' }}"></span>
                        </button>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <!-- Platform Audit Log -->
    <section class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-zinc-200 px-5 py-3 dark:border-zinc-800">
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-zinc-100">Platform Audit Stream</h3>
        </div>
        <div class="divide-y divide-zinc-200 dark:divide-zinc-800">
            @forelse($recentLogs as $log)
                <div class="flex items-center justify-between px-5 py-2.5 text-xs">
                    <div class="flex items-center gap-2.5">
                        <code class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[11px] dark:bg-zinc-800">{{ $log->action }}</code>
                        <span class="text-zinc-600 dark:text-zinc-400">{{ $log->user?->name ?? 'System' }}</span>
                        @if($log->tenant)
                            <span class="rounded border border-zinc-200 px-1.5 py-0.5 text-[10px] text-zinc-500 dark:border-zinc-700">{{ $log->tenant->name }}</span>
                        @endif
                    </div>
                    <span class="text-[11px] text-zinc-400">{{ $log->created_at?->diffForHumans() }}</span>
                </div>
            @empty
                <div class="px-5 py-5 text-center text-xs text-zinc-500">No audit events recorded yet.</div>
            @endforelse
        </div>
    </section>
</div>
