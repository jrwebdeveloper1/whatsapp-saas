<div class="space-y-6">
    <div class="border-b border-zinc-200 pb-5 dark:border-zinc-800">
        <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Template Builder</h2>
        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
            Design Meta-approved templates with 25-day media caching, Resumable Upload <code class="font-mono">header_handle</code>, and live WhatsApp preview.
        </p>
    </div>

    <!-- Split-Screen Builder -->
    <div class="grid gap-6 lg:grid-cols-12">
        <!-- Left: Form -->
        <form wire:submit="submitTemplate" class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900 lg:col-span-7">
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">WABA Number</label>
                    <select wire:model="wabaAccountId" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                        <option value="">Select WABA...</option>
                        @foreach($accounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->display_phone ?? $acc->phone_number_id }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Template Name (snake_case)</label>
                    <input type="text" wire:model.live="name" placeholder="order_confirmation_v1" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 font-mono text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                    @error('name') <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Category</label>
                    <select wire:model.live="category" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                        <option value="UTILITY">Utility</option>
                        <option value="MARKETING">Marketing</option>
                        <option value="AUTHENTICATION">Authentication</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Language</label>
                    <input type="text" wire:model.live="language" placeholder="en_US" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                </div>
            </div>

            <!-- Header -->
            <div class="space-y-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Header</label>
                <select wire:model.live="headerType" class="w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                    <option value="NONE">None</option>
                    <option value="TEXT">Text</option>
                    <option value="IMAGE">Image (Resumable Upload)</option>
                    <option value="VIDEO">Video (Resumable Upload)</option>
                    <option value="DOCUMENT">Document (Resumable Upload)</option>
                </select>

                @if($headerType === 'TEXT')
                    <input type="text" wire:model.live="headerText" placeholder="Header text..." class="w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                @elseif(in_array($headerType, ['IMAGE', 'VIDEO', 'DOCUMENT']))
                    <input type="file" wire:model="headerFile" class="block w-full text-xs text-zinc-500">
                    <input type="text" wire:model="headerHandle" placeholder="Or paste existing header_handle..." class="w-full rounded-lg border border-zinc-200 px-3 py-1.5 font-mono text-[11px] dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                @endif
            </div>

            <!-- Body -->
            <div class="space-y-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Body (use @{{1}}, @{{2}} variables)</label>
                <textarea wire:model.live="bodyText" rows="4" class="w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"></textarea>

                @if($variables !== [])
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach($variables as $varNum)
                            <div>
                                <label class="text-[11px] text-zinc-500">Sample for @{{ $varNum }}</label>
                                <input type="text" wire:model.live="bodySamples.{{ $varNum }}" class="mt-0.5 w-full rounded border border-zinc-200 px-2.5 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Footer -->
            <div class="border-t border-zinc-100 pt-3 dark:border-zinc-800">
                <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Footer (optional)</label>
                <input type="text" wire:model.live="footerText" maxlength="60" placeholder="Reply STOP to unsubscribe" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100">
            </div>

            <!-- Buttons -->
            <div class="space-y-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Buttons</span>
                    <div class="flex flex-wrap gap-1">
                        @foreach(['QUICK_REPLY' => '+ Quick Reply', 'URL' => '+ URL', 'PHONE_NUMBER' => '+ Phone', 'COPY_CODE' => '+ Copy Code', 'FLOW' => '+ Flow'] as $bType => $bLabel)
                            <button type="button" wire:click="addButton('{{ $bType }}')" class="rounded border border-zinc-200 px-2 py-0.5 text-[11px] text-zinc-600 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-300">{{ $bLabel }}</button>
                        @endforeach
                    </div>
                </div>

                @foreach($buttons as $idx => $btn)
                    <div wire:key="btn-{{ $idx }}" class="flex flex-wrap items-center gap-2 rounded-lg border border-zinc-200 p-2.5 dark:border-zinc-800">
                        <span class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-[10px] dark:bg-zinc-800">{{ $btn['type'] }}</span>
                        @if($btn['type'] !== 'COPY_CODE')
                            <input type="text" wire:model.live="buttons.{{ $idx }}.text" placeholder="Button label" class="flex-1 rounded border border-zinc-200 px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                        @else
                            <input type="text" wire:model.live="buttons.{{ $idx }}.example" placeholder="Coupon code (SAVE20)" class="flex-1 rounded border border-zinc-200 px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                        @endif
                        @if($btn['type'] === 'URL')
                            <input type="url" wire:model.live="buttons.{{ $idx }}.url" placeholder="https://..." class="flex-1 rounded border border-zinc-200 px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                        @elseif($btn['type'] === 'PHONE_NUMBER')
                            <input type="text" wire:model.live="buttons.{{ $idx }}.phone_number" placeholder="+15551234567" class="flex-1 rounded border border-zinc-200 px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                        @elseif($btn['type'] === 'FLOW')
                            <input type="text" wire:model.live="buttons.{{ $idx }}.flow_id" placeholder="Flow ID" class="flex-1 rounded border border-zinc-200 px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-950">
                        @endif
                        <button type="button" wire:click="removeButton({{ $idx }})" class="text-xs text-rose-500">✕</button>
                    </div>
                @endforeach
            </div>

            <button type="submit" class="w-full rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900">
                Submit Template to Meta
            </button>
        </form>

        <!-- Right: Live WhatsApp Preview -->
        <div class="lg:col-span-5">
            <div class="sticky top-20 rounded-xl border border-zinc-200 bg-[#efeae2] p-5 dark:border-zinc-800 dark:bg-zinc-900">
                <p class="mb-3 text-[11px] font-semibold uppercase tracking-wider text-zinc-500">Live WhatsApp Preview</p>
                <div class="max-w-sm rounded-xl rounded-tl-none bg-white p-3 shadow-xs dark:bg-zinc-800">
                    @if($headerType === 'TEXT' && $headerText !== '')
                        <p class="mb-1.5 text-xs font-bold text-zinc-900 dark:text-zinc-100">{{ $headerText }}</p>
                    @elseif(in_array($headerType, ['IMAGE', 'VIDEO', 'DOCUMENT']))
                        <div class="mb-2 flex h-28 items-center justify-center rounded-lg bg-zinc-100 text-xs font-medium text-zinc-500 dark:bg-zinc-700 dark:text-zinc-300">
                            {{ $headerType }} HEADER
                        </div>
                    @endif

                    <p class="whitespace-pre-line text-xs leading-relaxed text-zinc-800 dark:text-zinc-200">{{ $previewBody }}</p>

                    @if($footerText !== '')
                        <p class="mt-2 text-[11px] text-zinc-400">{{ $footerText }}</p>
                    @endif

                    @if($buttons !== [])
                        <div class="mt-3 divide-y divide-zinc-100 border-t border-zinc-100 pt-1 dark:divide-zinc-700 dark:border-zinc-700">
                            @foreach($buttons as $btn)
                                <div class="py-1.5 text-center text-xs font-medium text-[#00a884]">
                                    {{ $btn['type'] === 'COPY_CODE' ? 'Copy Code: ' . ($btn['example'] ?: 'SAVE20') : ($btn['text'] ?: $btn['type']) }}
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Existing Templates -->
    <div class="divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900">
        @forelse($templates as $tpl)
            <div class="flex items-center justify-between px-5 py-3 text-xs">
                <div>
                    <span class="font-mono font-semibold text-zinc-900 dark:text-zinc-100">{{ $tpl->name }}</span>
                    <span class="ml-2 text-zinc-500">{{ $tpl->language }} · {{ $tpl->category }}</span>
                    @if($tpl->rejection_reason ?? $tpl->rejected_reason)
                        <p class="mt-0.5 text-[11px] text-rose-500">{{ $tpl->rejection_reason ?? $tpl->rejected_reason }}</p>
                    @endif
                </div>
                <span class="rounded-full px-2 py-0.5 text-[10px] font-medium {{ $tpl->status === 'APPROVED' ? 'bg-emerald-500/10 text-emerald-600' : ($tpl->status === 'REJECTED' ? 'bg-rose-500/10 text-rose-600' : 'bg-amber-500/10 text-amber-600') }}">
                    {{ $tpl->status }}
                </span>
            </div>
        @empty
            <div class="px-5 py-6 text-center text-xs text-zinc-500">No templates synced or submitted yet.</div>
        @endforelse
    </div>
</div>
