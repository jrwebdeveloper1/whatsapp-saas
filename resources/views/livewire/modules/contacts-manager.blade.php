<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800 sm:flex-row sm:items-center">
        <div>
            <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Contacts, Segments & Compliance</h2>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                E.164 normalized directory, dynamic audience segments, automatic STOP/UNSUBSCRIBE opt-outs, and DPDP/GDPR data tools.
            </p>
        </div>

        <div class="flex items-center gap-1 rounded-lg border border-zinc-200 bg-white p-1 dark:border-zinc-800 dark:bg-zinc-900">
            @foreach(['contacts' => 'Contacts', 'segments' => 'Segments', 'import' => 'Import CSV/XLSX'] as $tabKey => $tabLabel)
                <button
                    type="button"
                    wire:click="$set('activeTab', '{{ $tabKey }}')"
                    class="rounded-md px-3 py-1 text-xs font-medium transition-colors {{ $activeTab === $tabKey ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400' }}"
                >
                    {{ $tabLabel }}
                </button>
            @endforeach
        </div>
    </div>

    @if($activeTab === 'contacts')
        <div class="flex flex-wrap items-center gap-2">
            <input type="search" wire:model.live.debounce.200ms="search" placeholder="Search name or E.164 phone..." class="w-64 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-100">
            <select wire:model.live="optInFilter" class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200">
                <option value="all">All consent states</option>
                <option value="1">Opted In</option>
                <option value="0">Opted Out</option>
            </select>
        </div>

        <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
            @forelse($contacts as $contact)
                <div wire:key="contact-{{ $contact->id }}" class="flex flex-col justify-between gap-3 px-5 py-3.5 sm:flex-row sm:items-center">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $contact->name ?? $contact->profile_name ?? 'Unnamed' }}</span>
                            <span class="font-mono text-xs text-zinc-500">{{ $contact->phone_e164 ?? $contact->wa_id }}</span>
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-medium {{ $contact->opted_in ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-rose-500/10 text-rose-600 dark:text-rose-400' }}">
                                {{ $contact->opted_in ? 'Opted In' : 'Opted Out' }}
                            </span>
                            @if($contact->anonymized_at)
                                <span class="rounded-full bg-zinc-200 px-2 py-0.5 text-[10px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400">Anonymized</span>
                            @endif
                        </div>
                        @if(! empty($contact->tags_json))
                            <div class="flex flex-wrap gap-1">
                                @foreach($contact->tags_json as $tag)
                                    <span class="rounded bg-zinc-100 px-1.5 py-0.5 text-[10px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $tag }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        <button type="button" wire:click="exportJson({{ $contact->id }})" class="rounded-md border border-zinc-200 px-2.5 py-1 text-[11px] font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300">Export JSON</button>
                        <button type="button" wire:click="exportCsv({{ $contact->id }})" class="rounded-md border border-zinc-200 px-2.5 py-1 text-[11px] font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300">Export CSV</button>
                        @if(! $contact->anonymized_at)
                            <button
                                type="button"
                                wire:click="anonymizeContact({{ $contact->id }})"
                                wire:confirm="Permanently anonymize this contact's PII per DPDP/GDPR? Aggregate billing counts will be preserved."
                                class="rounded-md border border-rose-200 px-2.5 py-1 text-[11px] font-medium text-rose-600 hover:bg-rose-50 dark:border-rose-900/50 dark:text-rose-400"
                            >
                                Forget / Anonymize
                            </button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="px-5 py-8 text-center text-xs text-zinc-500">No contacts found.</div>
            @endforelse
        </div>
    @elseif($activeTab === 'segments')
        <form wire:submit="createSegment" class="grid gap-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900 sm:grid-cols-4">
            <input type="text" wire:model="segmentName" placeholder="Segment name (e.g. VIP Opted-in)" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
            <input type="text" wire:model="segmentTag" placeholder="Filter by tag (optional)" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
            <select wire:model="segmentOptedIn" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                <option value="all">Any consent</option>
                <option value="1">Opted In only</option>
                <option value="0">Opted Out only</option>
            </select>
            <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Create Segment</button>
        </form>

        <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
            @forelse($segments as $seg)
                <div class="flex items-center justify-between px-5 py-3.5 text-xs">
                    <div>
                        <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $seg->name }}</span>
                        <span class="ml-2 font-mono text-[11px] text-zinc-500">{{ json_encode($seg->rules_json) }}</span>
                    </div>
                    <span class="rounded-full bg-zinc-100 px-2.5 py-0.5 font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $seg->cached_count }} contacts</span>
                </div>
            @empty
                <div class="px-5 py-8 text-center text-xs text-zinc-500">No segments created yet.</div>
            @endforelse
        </div>
    @else
        <form wire:submit="queueImport" class="space-y-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">CSV / XLSX File</label>
                    <input type="file" wire:model="importFile" accept=".csv,.txt,.xlsx" class="mt-1 block w-full text-xs text-zinc-500">
                    @error('importFile') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Default Country Code</label>
                    <input type="text" wire:model="defaultCountryCode" placeholder="1" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Default Tags (comma-separated)</label>
                    <input type="text" wire:model="defaultTags" placeholder="vip, newsletter" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                </div>
            </div>
            <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">
                Queue E.164 Contact Import
            </button>
        </form>
    @endif
</div>
