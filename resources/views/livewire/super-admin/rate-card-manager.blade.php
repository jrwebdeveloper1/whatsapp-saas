<div class="space-y-6">
    <div class="border-b border-zinc-200 pb-5 dark:border-zinc-800">
        <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Meta Rate-Card Manager</h2>
        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
            Configure Meta conversation pricing + SaaS markup by country code, category, and currency (INR / USD).
        </p>
    </div>

    <form wire:submit="saveRate" class="grid gap-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900 sm:grid-cols-6">
        <input type="text" wire:model="countryCode" placeholder="Country (IN, US, *)" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
        <select wire:model="category" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
            <option value="marketing">marketing</option>
            <option value="utility">utility</option>
            <option value="authentication">authentication</option>
            <option value="service">service</option>
            <option value="meta_business_agent">meta_business_agent</option>
        </select>
        <select wire:model="currency" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
            <option value="INR">INR</option>
            <option value="USD">USD</option>
        </select>
        <input type="number" wire:model="metaCostCents" placeholder="Meta cost (cents/paise)" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
        <input type="number" wire:model="saasMarkupCents" placeholder="SaaS markup" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
        <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Save Rate</button>
    </form>

    <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
        @forelse($rates as $r)
            <div class="flex items-center justify-between px-5 py-3 text-xs">
                <div class="flex items-center gap-3">
                    <span class="rounded bg-zinc-100 px-2 py-0.5 font-mono font-semibold dark:bg-zinc-800">{{ $r->country_code }}</span>
                    <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $r->category }}</span>
                    <span class="text-zinc-500">{{ $r->currency }}</span>
                </div>
                <div class="font-mono text-zinc-600 dark:text-zinc-300">
                    Meta: {{ $r->meta_cost_cents }} + Markup: {{ $r->saas_markup_cents }} = <strong>{{ $r->totalCents() }}</strong>
                </div>
            </div>
        @empty
            <div class="px-5 py-6 text-center text-xs text-zinc-500">No pricing rates configured yet.</div>
        @endforelse
    </div>
</div>
