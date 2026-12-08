<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 border-b border-zinc-200 pb-5 dark:border-zinc-800 sm:flex-row sm:items-center">
        <div>
            <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Visual Chatbot Flow Builder</h2>
            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                Redis-backed stateful flows per WABA number with automatic Coexistence bot suppression when the owner replies on their mobile app.
            </p>
        </div>
        <button type="button" wire:click="saveFlow" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900">
            Save Flow
        </button>
    </div>

    <!-- Trigger & WABA Config -->
    <div class="grid gap-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900 sm:grid-cols-4">
        <select wire:model="wabaAccountId" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
            <option value="">Select WABA...</option>
            @foreach($accounts as $acc)
                <option value="{{ $acc->id }}">{{ $acc->display_phone ?? $acc->phone_number_id }}</option>
            @endforeach
        </select>
        <input type="text" wire:model="name" placeholder="Flow Name" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
        <select wire:model="triggerType" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
            <option value="keyword">Trigger: Keyword</option>
            <option value="regex">Trigger: Regex</option>
            <option value="ctwa_ad">Trigger: CTWA Ad Referral</option>
        </select>
        <input type="text" wire:model="triggerValue" placeholder="Keyword or /regex/" class="rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
    </div>

    <!-- Node Palette -->
    <div class="flex flex-wrap gap-1.5">
        @foreach(['text_media' => '+ Text/Media', 'interactive_buttons' => '+ Buttons (max 3)', 'list_menu' => '+ List Menu (max 10)', 'conditional' => '+ Conditional', 'http_api_call' => '+ HTTP API', 'human_handoff' => '+ Human Handoff'] as $nType => $nLabel)
            <button type="button" wire:click="addNode('{{ $nType }}')" class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300">{{ $nLabel }}</button>
        @endforeach

        @if($flowsCommerceEnabled)
            <button type="button" wire:click="addNode('whatsapp_flow')" class="rounded-lg border border-emerald-300 bg-emerald-50 px-2.5 py-1.5 text-xs font-medium text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">+ WhatsApp Flow</button>
            <button type="button" wire:click="addNode('product_catalog')" class="rounded-lg border border-emerald-300 bg-emerald-50 px-2.5 py-1.5 text-xs font-medium text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">+ Product Catalog</button>
        @endif

        @if($aiAssistantEnabled)
            <button type="button" wire:click="addNode('ai_rag_reply')" class="rounded-lg border border-indigo-300 bg-indigo-50 px-2.5 py-1.5 text-xs font-medium text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-300">+ AI / LLM RAG</button>
        @endif
    </div>

    <!-- Visual Node Graph Canvas -->
    <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-zinc-50 p-6 dark:border-zinc-800 dark:bg-zinc-950">
        <div class="flex items-center gap-4">
            @foreach($nodes as $idx => $node)
                <div wire:key="node-{{ $node['id'] }}" class="w-56 shrink-0 rounded-xl border border-zinc-200 bg-white p-3.5 shadow-xs dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="flex items-center justify-between">
                        <span class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[10px] font-semibold uppercase text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $node['type'] }}</span>
                        <span class="font-mono text-[10px] text-zinc-400">{{ $node['id'] }}</span>
                    </div>
                    @if(isset($nodes[$idx]['data']['text']))
                        <input type="text" wire:model="nodes.{{ $idx }}.data.text" class="mt-2 w-full rounded border border-zinc-200 px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                    @endif
                </div>
                @if(! $loop->last)
                    <span class="text-zinc-400">→</span>
                @endif
            @endforeach
        </div>
    </div>

    <!-- Saved Flows -->
    <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
        @forelse($flows as $flow)
            <div class="flex items-center justify-between px-5 py-3 text-xs">
                <div>
                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $flow->name }}</span>
                    <span class="ml-2 font-mono text-[11px] text-zinc-500">{{ $flow->trigger_type }}: {{ $flow->trigger_value }}</span>
                </div>
                <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-medium text-emerald-600">{{ count($flow->nodes_json ?? []) }} nodes</span>
            </div>
        @empty
            <div class="px-5 py-6 text-center text-xs text-zinc-500">No chatbot flows saved yet.</div>
        @endforelse
    </div>
</div>
