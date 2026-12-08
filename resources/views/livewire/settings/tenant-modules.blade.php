<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800 sm:flex-row sm:items-center">
        <div>
            <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Workspace Modules</h2>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                Enable or disable capabilities for <span class="font-medium text-zinc-700 dark:text-zinc-300">{{ $tenant?->name }}</span>. Changes take effect immediately across routes, jobs, and UI.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <input
                type="search"
                wire:model.live.debounce.200ms="search"
                placeholder="Search modules..."
                class="w-48 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-400 focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-100"
            >
            <select
                wire:model.live="category"
                class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 focus:border-zinc-400 focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200"
            >
                <option value="all">All categories</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat }}">{{ ucfirst($cat) }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if(! $canManage)
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-300">
            You have read-only access to module settings. Contact a Workspace Owner or Admin to make changes.
        </div>
    @endif

    <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
        @forelse($modules as $module)
            <div wire:key="tenant-mod-{{ $module['key'] }}" class="flex items-center justify-between gap-4 px-5 py-4">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $module['name'] }}</span>
                        <span class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[10px] text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">{{ $module['key'] }}</span>
                        <span class="rounded-full border border-zinc-200 px-2 py-0.5 text-[10px] capitalize text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">{{ $module['category'] }}</span>
                        @if(! $module['is_globally_enabled'])
                            <span class="rounded-full bg-rose-500/10 px-2 py-0.5 text-[10px] font-medium text-rose-600 dark:text-rose-400">Disabled by Platform</span>
                        @endif
                    </div>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $module['description'] }}</p>
                </div>

                <button
                    type="button"
                    role="switch"
                    aria-checked="{{ $module['effective_enabled'] ? 'true' : 'false' }}"
                    wire:click="toggleModule('{{ $module['key'] }}')"
                    @disabled(! $canManage || ! $module['is_globally_enabled'])
                    class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-150 focus:outline-none disabled:cursor-not-allowed disabled:opacity-40 {{ $module['effective_enabled'] ? 'bg-zinc-900 dark:bg-emerald-500' : 'bg-zinc-200 dark:bg-zinc-700' }}"
                >
                    <span
                        class="pointer-events-none inline-block h-4 w-4 transform rounded-full bg-white shadow-xs transition duration-150 {{ $module['effective_enabled'] ? 'translate-x-4' : 'translate-x-0' }}"
                    ></span>
                </button>
            </div>
        @empty
            <div class="px-5 py-8 text-center text-xs text-zinc-500 dark:text-zinc-400">
                No modules match your filter.
            </div>
        @endforelse
    </div>

    <!-- Audit trail -->
    <div class="rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="border-b border-zinc-200 px-5 py-3 dark:border-zinc-800">
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-zinc-100">Module Change History</h3>
        </div>
        <div class="divide-y divide-zinc-200 dark:divide-zinc-800">
            @forelse($auditLogs as $log)
                <div class="flex items-center justify-between px-5 py-2.5 text-xs">
                    <div class="flex items-center gap-2.5">
                        <code class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[11px] dark:bg-zinc-800">{{ $log->metadata['module_key'] ?? $log->action }}</code>
                        <span class="text-zinc-500 dark:text-zinc-400">
                            set to
                            <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ ($log->new_values['is_enabled'] ?? false) ? 'enabled' : 'disabled' }}</span>
                            by {{ $log->user?->name ?? 'System' }}
                        </span>
                    </div>
                    <span class="text-[11px] text-zinc-400">{{ $log->created_at?->diffForHumans() }}</span>
                </div>
            @empty
                <div class="px-5 py-5 text-center text-xs text-zinc-500 dark:text-zinc-400">No module changes recorded yet.</div>
            @endforelse
        </div>
    </div>
</div>
