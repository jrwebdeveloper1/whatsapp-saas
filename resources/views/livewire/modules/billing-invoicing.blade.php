<div class="space-y-6">
    <div class="border-b border-zinc-200 pb-5 dark:border-zinc-800">
        <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Billing, Wallet & PDF Invoices</h2>
        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
            Prepaid conversation wallet, 1,000 free monthly service messages per number, and sequential GST/tax PDF invoices.
        </p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <p class="text-xs font-medium uppercase tracking-wider text-zinc-500">Wallet Balance</p>
            <p class="mt-1 text-3xl font-semibold text-zinc-900 dark:text-zinc-100">${{ number_format($balanceCents / 100, 2) }}</p>
        </div>

        <form wire:submit="topUp" class="grid gap-2 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900 sm:grid-cols-3">
            <input type="number" wire:model="topupAmountDollars" min="1" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
            <select wire:model="currency" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                <option value="USD">USD</option>
                <option value="INR">INR (18% GST)</option>
            </select>
            <input type="text" wire:model="gstin" placeholder="GSTIN (optional)" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
            <button type="submit" class="sm:col-span-3 rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Add Funds & Issue Invoice</button>
        </form>
    </div>

    <!-- Monthly 1,000 Free Service Quota -->
    @if($quotas->isNotEmpty())
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="mb-3 text-xs font-semibold uppercase tracking-wider text-zinc-500">Monthly Free Service Quota (1,000 / number)</h3>
            @foreach($quotas as $q)
                <div class="flex items-center justify-between py-1.5 text-xs">
                    <span>{{ $q->wabaAccount?->display_phone ?? $q->wabaAccount?->phone_number_id }}</span>
                    <span class="font-mono">{{ $q->free_used }} / 1000 used</span>
                </div>
            @endforeach
        </div>
    @endif

    <!-- Invoices -->
    <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
        <h3 class="mb-3 text-xs font-semibold uppercase tracking-wider text-zinc-500">Invoices</h3>
        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse($invoices as $inv)
                <div class="flex items-center justify-between py-2.5 text-xs">
                    <div>
                        <span class="font-mono font-semibold">{{ $inv->invoice_number }}</span>
                        <span class="ml-2 text-zinc-500">{{ $inv->currency }} {{ number_format($inv->total_cents / 100, 2) }}</span>
                        @if($inv->tax_cents > 0)
                            <span class="ml-2 text-[11px] text-zinc-400">(incl. GST {{ number_format($inv->tax_cents / 100, 2) }})</span>
                        @endif
                    </div>
                    <button type="button" wire:click="downloadInvoice({{ $inv->id }})" class="rounded border border-zinc-200 px-2.5 py-1 text-[11px] font-medium">Download PDF</button>
                </div>
            @empty
                <p class="py-3 text-xs text-zinc-500">No invoices issued yet.</p>
            @endforelse
        </div>
    </div>
</div>
