<div class="grid h-[calc(100vh-8rem)] gap-4 lg:grid-cols-12">
    <!-- Column 1: Conversations -->
    <div class="flex flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900 lg:col-span-3">
        <div class="space-y-2 border-b border-zinc-200 p-3 dark:border-zinc-800">
            <input type="search" wire:model.live.debounce.200ms="search" placeholder="Search conversations..." class="w-full rounded-lg border border-zinc-200 px-2.5 py-1.5 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
            <div class="flex flex-wrap gap-1 text-[11px]">
                @foreach(['all' => 'All', 'mine' => 'Mine', 'unassigned' => 'Unassigned', 'bot_paused' => 'Bot Paused'] as $fKey => $fLabel)
                    <button type="button" wire:click="$set('filter', '{{ $fKey }}')" class="rounded px-2 py-0.5 {{ $filter === $fKey ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800' }}">{{ $fLabel }}</button>
                @endforeach
            </div>
        </div>

        <div class="flex-1 divide-y divide-zinc-100 overflow-y-auto dark:divide-zinc-800">
            @forelse($conversations as $conv)
                <button
                    type="button"
                    wire:click="selectConversation({{ $conv->id }})"
                    class="w-full px-3.5 py-3 text-left transition-colors {{ $selectedConversationId === $conv->id ? 'bg-zinc-100 dark:bg-zinc-800/70' : 'hover:bg-zinc-50 dark:hover:bg-zinc-800/30' }}"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="truncate text-xs font-semibold text-zinc-900 dark:text-zinc-100">{{ $conv->contact?->name ?? $conv->contact?->phone_e164 ?? $conv->contact?->wa_id }}</span>
                        <span class="text-[10px] text-zinc-400">{{ $conv->last_message_at?->diffForHumans(short: true) }}</span>
                    </div>
                    <div class="mt-1 flex items-center gap-1.5 text-[10px]">
                        @if($conv->assignedAgent)
                            <span class="rounded bg-zinc-200 px-1.5 py-0.5 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200">{{ $conv->assignedAgent->name }}</span>
                        @endif
                        @if($conv->bot_paused)
                            <span class="rounded bg-amber-500/10 px-1.5 py-0.5 text-amber-600 dark:text-amber-400">Bot paused ({{ $conv->bot_paused_by }})</span>
                        @endif
                    </div>
                </button>
            @empty
                <div class="p-6 text-center text-xs text-zinc-500">No conversations found.</div>
            @endforelse
        </div>
    </div>

    <!-- Column 2: Message Thread & Composer -->
    <div class="flex flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900 lg:col-span-6">
        @if($activeConversation)
            @php
                $windowOpen = $activeConversation->hasOpenWindow();
                $expiresAt = $activeConversation->free_entry_point_until ?? $activeConversation->window_expires_at;
            @endphp
            <div
                x-data="{
                    viewers: [],
                    init() {
                        if (window.Echo) {
                            window.Echo.join('conversation.{{ $activeConversation->id }}')
                                .here((users) => { this.viewers = users; })
                                .joining((u) => { this.viewers.push(u); })
                                .leaving((u) => { this.viewers = this.viewers.filter(x => x.id !== u.id); });
                        }
                    }
                }"
                class="flex items-center justify-between border-b border-zinc-200 px-4 py-3 dark:border-zinc-800"
            >
                <div>
                    <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $activeConversation->contact?->name ?? $activeConversation->contact?->phone_e164 }}</p>
                    <p class="font-mono text-[11px] text-zinc-500">{{ $activeConversation->contact?->phone_e164 ?? $activeConversation->contact?->wa_id }}</p>
                    <template x-if="viewers.length > 1">
                        <p class="text-[10px] font-medium text-amber-600" x-text="viewers.map(v => v.name).join(', ') + ' viewing'"></p>
                    </template>
                </div>

                <div class="flex items-center gap-2 text-[11px]">
                    @if($windowOpen && $expiresAt)
                        <span class="rounded-full bg-emerald-500/10 px-2.5 py-1 font-medium text-emerald-600 dark:text-emerald-400">
                            24h Window: {{ $expiresAt->diffForHumans(parts: 2) }}
                        </span>
                    @else
                        <span class="rounded-full bg-rose-500/10 px-2.5 py-1 font-medium text-rose-600 dark:text-rose-400">
                            Window Expired
                        </span>
                    @endif

                    @if($activeConversation->bot_paused)
                        <button type="button" wire:click="resumeBot" class="rounded-md border border-amber-300 px-2 py-1 font-medium text-amber-700 hover:bg-amber-50 dark:border-amber-800 dark:text-amber-300">
                            Resume Bot
                        </button>
                    @endif
                </div>
            </div>

            <div class="flex-1 space-y-3 overflow-y-auto p-4">
                @foreach($messages as $msg)
                    <div class="flex flex-col {{ $msg->direction === 'outbound' ? 'items-end' : 'items-start' }}">
                        <div class="max-w-md rounded-xl px-3.5 py-2 text-xs {{ $msg->direction === 'outbound' ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100' }}">
                            @if($msg->context_wamid)
                                <div class="mb-1.5 rounded border-l-2 border-emerald-500 bg-black/5 px-2 py-1 text-[10px] opacity-80 dark:bg-white/10">
                                    Replying to {{ $msg->context_wamid }}
                                </div>
                            @endif

                            @if($msg->type === 'audio' && $msg->media_path)
                                <audio controls class="h-8 max-w-xs" src="{{ app(\App\Services\WhatsApp\WabaMediaService::class)->signedUrl($msg) }}"></audio>
                            @else
                                <p class="whitespace-pre-line">{{ $msg->body ?? '[' . strtoupper($msg->type) . ']' }}</p>
                            @endif

                            @if($msg->reaction_emoji)
                                <span class="mt-1 inline-block rounded-full bg-white px-1.5 py-0.5 text-xs shadow-xs dark:bg-zinc-700">{{ $msg->reaction_emoji }}</span>
                            @endif
                        </div>
                        <div class="mt-1 flex items-center gap-1.5 text-[10px] text-zinc-400">
                            <span class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400">{{ $msg->origin }}</span>
                            <span>{{ $msg->sent_at?->format('H:i') ?? $msg->created_at?->format('H:i') }}</span>
                            @if($msg->direction === 'outbound')
                                <span>· {{ $msg->status }}</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Composer / Locked Window -->
            <div class="border-t border-zinc-200 p-3 dark:border-zinc-800">
                @if($windowOpen)
                    @if($showCannedSuggestions && $cannedResponses->isNotEmpty())
                        <div class="mb-2 max-h-32 overflow-y-auto rounded-lg border border-zinc-200 bg-zinc-50 p-1.5 dark:border-zinc-700 dark:bg-zinc-950">
                            @foreach($cannedResponses as $cr)
                                <button type="button" wire:click="insertCanned(@js($cr->body))" class="flex w-full items-center justify-between rounded px-2 py-1 text-left text-xs hover:bg-zinc-200/60 dark:hover:bg-zinc-800">
                                    <span class="font-mono font-semibold">/{{ $cr->shortcut }}</span>
                                    <span class="truncate text-zinc-500">{{ $cr->title }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif

                    <form wire:submit="sendReply" class="flex gap-2">
                        <input type="text" wire:model.live="replyText" placeholder="Type a reply or / for canned responses..." class="flex-1 rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                        <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Send</button>
                    </form>
                @else
                    <div class="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-300 sm:flex-row sm:items-center">
                        <span class="flex-1">24h Customer Service Window expired (mobile echoes do not extend API window). Send an approved template:</span>
                        <select wire:model="selectedTemplateId" class="rounded border border-amber-300 bg-white px-2 py-1 text-xs text-zinc-900">
                            <option value="">Choose template...</option>
                            @foreach($templates as $tpl)
                                <option value="{{ $tpl->id }}">{{ $tpl->name }}</option>
                            @endforeach
                        </select>
                        <button type="button" wire:click="sendTemplateReply" class="rounded bg-zinc-900 px-3 py-1.5 text-xs font-semibold text-white">Send Template</button>
                    </div>
                @endif
            </div>
        @else
            <div class="flex flex-1 items-center justify-center text-xs text-zinc-500">Select a conversation to view messages.</div>
        @endif
    </div>

    <!-- Column 3: Details & Canned Responses -->
    <div class="flex flex-col gap-4 overflow-y-auto rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900 lg:col-span-3">
        @if($activeConversation)
            <div class="space-y-2 border-b border-zinc-200 pb-4 dark:border-zinc-800">
                <h4 class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Routing</h4>
                <p class="text-xs text-zinc-700 dark:text-zinc-300">
                    Assigned: <strong>{{ $activeConversation->assignedAgent?->name ?? 'Unassigned' }}</strong>
                </p>
                <button type="button" wire:click="roundRobinAssign" class="w-full rounded-lg border border-zinc-200 px-3 py-1.5 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300">
                    Round-Robin Assign
                </button>
            </div>
        @endif

        <div class="space-y-2">
            <h4 class="text-xs font-semibold uppercase tracking-wider text-zinc-500">Add /Canned-Response</h4>
            <form wire:submit="createCannedResponse" class="space-y-2">
                <input type="text" wire:model="cannedShortcut" placeholder="/shortcut (e.g. pricing)" class="w-full rounded border border-zinc-200 px-2.5 py-1.5 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                <input type="text" wire:model="cannedTitle" placeholder="Title" class="w-full rounded border border-zinc-200 px-2.5 py-1.5 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                <textarea wire:model="cannedBody" rows="2" placeholder="Message body..." class="w-full rounded border border-zinc-200 px-2.5 py-1.5 text-xs dark:border-zinc-700 dark:bg-zinc-950"></textarea>
                <button type="submit" class="w-full rounded-lg bg-zinc-900 px-3 py-1.5 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Save Shortcut</button>
            </form>
        </div>
    </div>
</div>
