<div class="space-y-6">
    <div class="border-b border-zinc-200 pb-5 dark:border-zinc-800">
        <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Broadcast Campaigns</h2>
        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
            3-step campaign wizard with Coexistence throughput protection (18 MPS / 80 MPS), 25-day cached media reuse, and atomic wallet safeguards.
        </p>
    </div>

    <!-- 3-Step Wizard -->
    <div class="rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="mb-5 flex items-center gap-3 text-xs">
            <span class="rounded-full px-2.5 py-0.5 font-medium {{ $step === 1 ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800' }}">1. Number & Audience</span>
            <span class="text-zinc-300 dark:text-zinc-700">→</span>
            <span class="rounded-full px-2.5 py-0.5 font-medium {{ $step === 2 ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800' }}">2. Template & Media</span>
            <span class="text-zinc-300 dark:text-zinc-700">→</span>
            <span class="rounded-full px-2.5 py-0.5 font-medium {{ $step === 3 ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800' }}">3. Schedule & Send</span>
        </div>

        @if($step === 1)
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Campaign Name</label>
                    <input type="text" wire:model="name" placeholder="Spring Launch" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                    @error('name') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">WhatsApp Number</label>
                    <select wire:model.live="wabaAccountId" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                        <option value="">Select WABA...</option>
                        @foreach($accounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->display_phone ?? $acc->phone_number_id }} ({{ $acc->isCoexistence() ? '18 MPS Coexistence' : '80 MPS Cloud API' }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Audience Segment</label>
                    <select wire:model.live="segmentId" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                        <option value="">All Opted-In Contacts</option>
                        @foreach($segments as $seg)
                            <option value="{{ $seg->id }}">{{ $seg->name }} ({{ $seg->cached_count }})</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="mt-4 flex items-center justify-between">
                <span class="text-xs text-zinc-500">Eligible recipients (excluding opted-out): <strong class="text-zinc-900 dark:text-zinc-100">{{ $eligibleCount }}</strong></span>
                <button type="button" wire:click="nextStep" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Continue →</button>
            </div>
        @elseif($step === 2)
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Template</label>
                    <select wire:model.live="templateId" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                        <option value="">Select Template...</option>
                        @foreach($templates as $tpl)
                            <option value="{{ $tpl->id }}">{{ $tpl->name }} ({{ $tpl->language }} · {{ $tpl->status }})</option>
                        @endforeach
                    </select>
                    @error('templateId') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Reuse Cached Media (25-day cache)</label>
                    <select wire:model="mediaCacheId" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                        <option value="">None / Upload new below</option>
                        @foreach($cachedMedia as $mc)
                            <option value="{{ $mc->id }}">{{ $mc->mime_type }} ({{ $mc->meta_media_id ?? 'header' }})</option>
                        @endforeach
                    </select>
                    <input type="file" wire:model="mediaFile" class="mt-2 block w-full text-xs text-zinc-500">
                </div>
            </div>
            <div class="mt-4 flex items-center justify-between">
                <button type="button" wire:click="previousStep" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs font-medium text-zinc-600 dark:border-zinc-700">← Back</button>
                <button type="button" wire:click="nextStep" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Continue →</button>
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Delivery Timing</label>
                    <select wire:model.live="sendMode" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                        <option value="now">Send Immediately</option>
                        <option value="later">Schedule for Later</option>
                    </select>
                </div>
                @if($exceedsDailyTier)
                    <div class="sm:col-span-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-300">
                        <p class="font-semibold">Deliverability Guardrail: Audience ({{ $eligibleCount }}) exceeds daily messaging tier ({{ $dailyLimit }}/day).</p>
                        <label class="mt-2 flex items-center gap-2">
                            <input type="checkbox" wire:model="dripEnabled" class="rounded">
                            <span>Enable automatic multi-day drip batching ({{ (int) ceil($eligibleCount / max(1, $dailyLimit)) }} days)</span>
                        </label>
                    </div>
                @endif
                @if($sendMode === 'later')
                    <div>
                        <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Scheduled Date & Time</label>
                        <input type="datetime-local" wire:model="scheduledAt" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                    </div>
                @endif
            </div>
            <div class="mt-4 flex items-center justify-between">
                <button type="button" wire:click="previousStep" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs font-medium text-zinc-600 dark:border-zinc-700">← Back</button>
                <button type="button" wire:click="launchCampaign" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-500">
                    {{ $sendMode === 'later' ? 'Schedule Campaign' : 'Launch Campaign' }} ({{ $eligibleCount }} recipients)
                </button>
            </div>
        @endif
    </div>

    <!-- Campaigns & Funnel Counters -->
    <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
        @forelse($campaigns as $camp)
            <div class="flex flex-col justify-between gap-3 px-5 py-4 sm:flex-row sm:items-center">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $camp->name }}</span>
                        <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-[10px] font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $camp->status->label() }}</span>
                    </div>
                    <div class="flex flex-wrap gap-3 font-mono text-[11px] text-zinc-500">
                        <span>Total: {{ $camp->total_count }}</span>
                        <span>Sent: {{ $camp->sent_count }}</span>
                        <span>Delivered: {{ $camp->delivered_count }}</span>
                        <span>Read: {{ $camp->read_count }}</span>
                        <span class="text-rose-500">Failed: {{ $camp->failed_count }}</span>
                    </div>
                    @if($camp->paused_reason)
                        <p class="text-[11px] text-amber-600 dark:text-amber-400">{{ $camp->paused_reason }}</p>
                    @endif
                </div>

                @if($camp->status === \App\Enums\CampaignStatus::Running || $camp->status->isPaused())
                    <button type="button" wire:click="togglePause({{ $camp->id }})" class="rounded-lg border border-zinc-200 px-3 py-1.5 text-xs font-medium text-zinc-700 dark:border-zinc-700 dark:text-zinc-300">
                        {{ $camp->status === \App\Enums\CampaignStatus::Running ? 'Pause' : 'Resume' }}
                    </button>
                @endif
            </div>
        @empty
            <div class="px-5 py-8 text-center text-xs text-zinc-500">No campaigns created yet.</div>
        @endforelse
    </div>
</div>
