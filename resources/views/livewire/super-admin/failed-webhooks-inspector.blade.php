<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800 sm:flex-row sm:items-center">
        <div>
            <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Failed Webhooks (Dead-Letter Queue)</h2>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                Inspect failed Meta webhook payloads, review stack traces, and replay them back onto Horizon queues with one click.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <select wire:model.live="statusFilter" class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200">
                <option value="failed">Failed</option>
                <option value="replayed">Replayed</option>
                <option value="resolved">Resolved</option>
                <option value="all">All statuses</option>
            </select>

            <select wire:model.live="queueFilter" class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200">
                <option value="all">All queues</option>
                <option value="webhooks-realtime">webhooks-realtime</option>
                <option value="webhooks-history-sync">webhooks-history-sync</option>
                <option value="media-sync">media-sync</option>
            </select>
        </div>
    </div>

    <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
        @forelse($records as $record)
            <div wire:key="dlq-{{ $record->id }}" class="p-4">
                <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-semibold text-zinc-900 dark:text-zinc-100">#{{ $record->id }}</span>
                            <span class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[11px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $record->queue }}</span>
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-medium {{ $record->status === 'failed' ? 'bg-rose-500/10 text-rose-600 dark:text-rose-400' : ($record->status === 'replayed' ? 'bg-amber-500/10 text-amber-600 dark:text-amber-400' : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400') }}">
                                {{ ucfirst($record->status) }}
                            </span>
                            @if($record->tenant)
                                <span class="text-xs text-zinc-500">{{ $record->tenant->name }}</span>
                            @endif
                            <span class="text-[11px] text-zinc-400">{{ $record->failed_at?->diffForHumans() }} · {{ $record->attempts }} attempt(s)</span>
                        </div>
                        <p class="truncate text-xs text-rose-600 dark:text-rose-400">{{ $record->exception_message }}</p>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            wire:click="inspect({{ $record->id }})"
                            class="rounded-lg border border-zinc-200 px-3 py-1.5 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800"
                        >
                            {{ $inspectingId === $record->id ? 'Hide Payload' : 'Inspect' }}
                        </button>
                        <button
                            type="button"
                            wire:click="replay({{ $record->id }})"
                            class="rounded-lg bg-zinc-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-200"
                        >
                            Replay
                        </button>
                        @if($record->status !== 'resolved')
                            <button
                                type="button"
                                wire:click="markResolved({{ $record->id }})"
                                class="rounded-lg border border-zinc-200 px-2.5 py-1.5 text-xs text-zinc-500 hover:bg-zinc-50 dark:border-zinc-700 dark:hover:bg-zinc-800"
                            >
                                Resolve
                            </button>
                        @endif
                    </div>
                </div>

                @if($inspected && $inspected->id === $record->id)
                    <div class="mt-4 space-y-3 rounded-lg border border-zinc-200 bg-zinc-50 p-3.5 dark:border-zinc-800 dark:bg-zinc-950">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-zinc-500">Raw Webhook Payload</p>
                            <pre class="mt-1 max-h-60 overflow-auto rounded bg-zinc-900 p-3 font-mono text-[11px] text-zinc-100">{{ json_encode($inspected->payload_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                        </div>
                        @if($inspected->exception_trace)
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-zinc-500">Exception Trace</p>
                                <pre class="mt-1 max-h-40 overflow-auto rounded bg-zinc-900 p-3 font-mono text-[11px] text-rose-300">{{ $inspected->exception_trace }}</pre>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <div class="px-5 py-8 text-center text-xs text-zinc-500 dark:text-zinc-400">
                No failed webhooks match the current filter.
            </div>
        @endforelse
    </div>
</div>
