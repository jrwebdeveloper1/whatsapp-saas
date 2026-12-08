<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800 sm:flex-row sm:items-center">
        <div>
            <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Analytics & Reports</h2>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                Delivery funnel, Mobile App vs Cloud API channel split, error breakdown, and agent SLA metrics.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <input type="date" wire:model.live="startDate" class="rounded-lg border border-zinc-200 px-2.5 py-1.5 text-xs dark:border-zinc-700 dark:bg-zinc-900">
            <input type="date" wire:model.live="endDate" class="rounded-lg border border-zinc-200 px-2.5 py-1.5 text-xs dark:border-zinc-700 dark:bg-zinc-900">
            <select wire:model.live="wabaAccountId" class="rounded-lg border border-zinc-200 px-2.5 py-1.5 text-xs dark:border-zinc-700 dark:bg-zinc-900">
                <option value="">All Numbers</option>
                @foreach($accounts as $acc)
                    <option value="{{ $acc->id }}">{{ $acc->display_phone ?? $acc->phone_number_id }}</option>
                @endforeach
            </select>
            <button type="button" wire:click="queueExport('csv')" class="rounded-lg border border-zinc-200 px-3 py-1.5 text-xs font-medium dark:border-zinc-700">Export CSV</button>
            <button type="button" wire:click="queueExport('pdf')" class="rounded-lg bg-zinc-900 px-3 py-1.5 text-xs font-medium text-white dark:bg-zinc-100 dark:text-zinc-900">Export PDF</button>
        </div>
    </div>

    <!-- Delivery Funnel -->
    <div class="grid gap-3 sm:grid-cols-6">
        @foreach($summary['funnel'] as $stage => $count)
            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-500">{{ $stage }}</p>
                <p class="mt-1 text-2xl font-semibold text-zinc-900 dark:text-zinc-100">{{ $count }}</p>
            </div>
        @endforeach
    </div>

    <!-- Channel Split & SLA -->
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Channel Split</h3>
            <div class="mt-3 grid grid-cols-2 gap-4">
                <div>
                    <p class="text-xs text-zinc-500">Mobile App Free Echoes</p>
                    <p class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">{{ $summary['channel_split']['mobile_app_free_echoes'] }}</p>
                </div>
                <div>
                    <p class="text-xs text-zinc-500">Cloud API</p>
                    <p class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">{{ $summary['channel_split']['cloud_api'] }}</p>
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Agent SLA</h3>
            <div class="mt-3 grid grid-cols-2 gap-4">
                <div>
                    <p class="text-xs text-zinc-500">Avg First Response Time</p>
                    <p class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">{{ $summary['sla']['avg_frt_seconds'] !== null ? $summary['sla']['avg_frt_seconds'] . 's' : '—' }}</p>
                </div>
                <div>
                    <p class="text-xs text-zinc-500">Avg Resolution Time</p>
                    <p class="text-xl font-semibold text-zinc-900 dark:text-zinc-100">{{ $summary['sla']['avg_resolution_seconds'] !== null ? $summary['sla']['avg_resolution_seconds'] . 's' : '—' }}</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Error Breakdown -->
    <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <h3 class="mb-3 text-xs font-semibold uppercase tracking-wider text-zinc-500">Meta Error Code Breakdown</h3>
        @forelse($summary['error_breakdown'] as $err)
            <div class="flex items-center justify-between border-t border-zinc-100 py-2 text-xs dark:border-zinc-800">
                <span class="font-mono font-semibold text-rose-600">{{ $err['error_code'] }} · {{ $err['error_message'] }}</span>
                <span class="font-semibold">{{ $err['total'] }}</span>
            </div>
        @empty
            <p class="text-xs text-zinc-500">No delivery errors recorded in this period.</p>
        @endforelse
    </div>
</div>
