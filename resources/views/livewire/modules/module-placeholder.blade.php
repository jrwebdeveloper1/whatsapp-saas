<div class="rounded-xl border border-zinc-200 bg-white p-8 dark:border-zinc-800 dark:bg-zinc-900">
    <div class="flex items-start justify-between gap-4">
        <div>
            <span class="inline-flex items-center rounded-full border border-zinc-200 px-2.5 py-0.5 text-[11px] font-medium capitalize text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                {{ $meta['category'] ?? 'module' }}
            </span>
            <h2 class="mt-3 text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
                {{ $meta['name'] }}
            </h2>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                {{ $meta['description'] }}
            </p>
        </div>
        <code class="rounded bg-zinc-100 px-2 py-1 font-mono text-xs text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
            {{ $moduleKey }}
        </code>
    </div>

    <div class="mt-6 rounded-lg border border-dashed border-zinc-200 bg-zinc-50 p-6 text-xs text-zinc-500 dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-400">
        This route is protected by <code class="font-mono text-zinc-700 dark:text-zinc-300">middleware(['auth', 'tenant', 'module:{{ $moduleKey }}'])</code>.
        Disabling <code class="font-mono text-zinc-700 dark:text-zinc-300">{{ $moduleKey }}</code> globally or for this tenant immediately hides the sidebar link and returns HTTP 403 here.
    </div>
</div>
