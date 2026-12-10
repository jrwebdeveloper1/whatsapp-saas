<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col justify-between gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800 sm:flex-row sm:items-center">
        <div>
            <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Customers</h2>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                Provision workspaces, manage plan subscriptions, adjust wallets, suspend access, and launch support impersonation.
            </p>
        </div>

        <button
            type="button"
            wire:click="openCreateModal"
            class="rounded-lg bg-zinc-900 px-3.5 py-2 text-xs font-semibold text-white transition-colors hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-200"
        >
            + Create Customer
        </button>
    </div>

    <!-- Filters -->
    <div class="flex flex-wrap items-center gap-2">
        <input
            type="search"
            wire:model.live.debounce.200ms="search"
            placeholder="Search business, owner, or email..."
            class="w-64 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-400 focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-100"
        >
        <select wire:model.live="statusFilter" class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200">
            <option value="all">All statuses</option>
            <option value="active">Active</option>
            <option value="trial">Trial</option>
            <option value="suspended">Suspended</option>
        </select>
        <select wire:model.live="planFilter" class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200">
            <option value="all">All plans</option>
            @foreach($plans as $plan)
                <option value="{{ $plan->id }}">{{ $plan->name }}</option>
            @endforeach
        </select>
    </div>

    <!-- Tenants Table -->
    <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <table class="w-full text-left text-xs">
            <thead class="border-b border-zinc-200 bg-zinc-50/70 text-[11px] font-medium uppercase tracking-wider text-zinc-500 dark:border-zinc-800 dark:bg-zinc-950/40 dark:text-zinc-400">
                <tr>
                    <th class="px-4 py-3">Business</th>
                    <th class="px-4 py-3">Owner</th>
                    <th class="px-4 py-3">Plan</th>
                    <th class="px-4 py-3">WABAs</th>
                    <th class="px-4 py-3">Wallet</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Created</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @forelse($tenants as $t)
                    @php $owner = $t->users->first(); @endphp
                    <tr wire:key="tenant-row-{{ $t->id }}" class="hover:bg-zinc-50/60 dark:hover:bg-zinc-800/30">
                        <td class="px-4 py-3">
                            <div class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $t->name }}</div>
                            <div class="font-mono text-[11px] text-zinc-400">{{ $t->slug }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="text-zinc-900 dark:text-zinc-100">{{ $owner?->name ?? '—' }}</div>
                            <div class="text-[11px] text-zinc-500">{{ $owner?->email ?? '—' }}</div>
                        </td>
                        <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">
                            {{ $t->subscription?->plan?->name ?? 'Custom' }}
                        </td>
                        <td class="px-4 py-3 font-mono text-zinc-700 dark:text-zinc-300">
                            {{ $t->waba_accounts_count }}
                        </td>
                        <td class="px-4 py-3 font-mono text-zinc-900 dark:text-zinc-100">
                            ${{ number_format(($t->wallet_balance_cents ?? 0) / 100, 2) }}
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-medium {{ $t->status === 'suspended' ? 'bg-rose-500/10 text-rose-600 dark:text-rose-400' : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' }}">
                                {{ ucfirst($t->status) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-[11px] text-zinc-500">
                            {{ $t->created_at?->format('Y-m-d') }}
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                <button type="button" wire:click="openWalletModal({{ $t->id }})" class="rounded border border-zinc-200 px-2 py-1 text-[11px] font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">
                                    Adjust Wallet
                                </button>
                                @if($t->status === 'suspended')
                                    <button type="button" wire:click="reactivateTenant({{ $t->id }})" class="rounded border border-emerald-200 px-2 py-1 text-[11px] font-medium text-emerald-700 hover:bg-emerald-50 dark:border-emerald-900/50 dark:text-emerald-400">
                                        Reactivate
                                    </button>
                                @else
                                    <button type="button" wire:click="suspendTenant({{ $t->id }})" class="rounded border border-rose-200 px-2 py-1 text-[11px] font-medium text-rose-600 hover:bg-rose-50 dark:border-rose-900/50 dark:text-rose-400">
                                        Suspend
                                    </button>
                                @endif
                                <button type="button" wire:click="startImpersonation({{ $t->id }})" class="rounded bg-zinc-900 px-2.5 py-1 text-[11px] font-medium text-white hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900">
                                    View as Customer
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-xs text-zinc-500">No customers match your filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Create Customer Slide-Over -->
    @if($showCreateModal)
        <div class="fixed inset-0 z-50 flex justify-end bg-zinc-950/50 backdrop-blur-xs">
            <div class="flex h-full w-full max-w-lg flex-col overflow-y-auto border-l border-zinc-200 bg-white p-6 shadow-xl dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between border-b border-zinc-200 pb-4 dark:border-zinc-800">
                    <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Create Customer</h3>
                    <button type="button" wire:click="$set('showCreateModal', false)" class="text-xs text-zinc-500 hover:text-zinc-900">✕</button>
                </div>

                <form wire:submit="createCustomer" class="mt-5 space-y-4">
                    <div>
                        <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Business Name</label>
                        <input type="text" wire:model="businessName" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                        @error('businessName') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Owner Name</label>
                            <input type="text" wire:model="ownerName" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                            @error('ownerName') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Owner Email</label>
                            <input type="email" wire:model="ownerEmail" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                            @error('ownerEmail') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Owner Phone</label>
                            <input type="text" wire:model="ownerPhone" placeholder="+15551234567" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Initial Plan (optional)</label>
                            <select wire:model.live="planId" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                                <option value="">Custom / No Plan</option>
                                @foreach($plans as $plan)
                                    <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @if($billingGloballyEnabled && ($moduleOverrides['billing_invoicing'] ?? false))
                        <div>
                            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Initial Wallet Credit ($ USD)</label>
                            <input type="number" wire:model="initialWalletDollars" min="0" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                        </div>
                    @endif

                    <div class="border-t border-zinc-200 pt-3 dark:border-zinc-800">
                        <p class="mb-2 text-xs font-medium text-zinc-700 dark:text-zinc-300">Module Overrides</p>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach($moduleDefinitions as $mKey => $mMeta)
                                <label class="flex items-center gap-2 rounded border border-zinc-200 px-2.5 py-1.5 text-[11px] dark:border-zinc-800">
                                    <input type="checkbox" wire:model.live="moduleOverrides.{{ $mKey }}" class="rounded">
                                    <span class="truncate">{{ $mMeta['name'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-3">
                        <button type="button" wire:click="$set('showCreateModal', false)" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs font-medium dark:border-zinc-700">Cancel</button>
                        <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Create & Send Invite</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Adjust Wallet Modal -->
    @if($showWalletModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/50 p-4 backdrop-blur-xs">
            <div class="w-full max-w-md rounded-xl border border-zinc-200 bg-white p-6 shadow-xl dark:border-zinc-800 dark:bg-zinc-900">
                <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Adjust Tenant Wallet</h3>
                <form wire:submit="submitWalletAdjustment" class="mt-4 space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <select wire:model="adjustType" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                            <option value="credit">Credit (+)</option>
                            <option value="debit">Debit (-)</option>
                        </select>
                        <input type="number" wire:model="adjustAmountDollars" min="1" placeholder="Amount ($)" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Mandatory Reason</label>
                        <input type="text" wire:model="adjustReason" placeholder="e.g. Promotional credit / Refund" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                        @error('adjustReason') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showWalletModal', false)" class="rounded-lg border border-zinc-200 px-3 py-1.5 text-xs dark:border-zinc-700">Cancel</button>
                        <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-1.5 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Apply Adjustment</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
