<div
    x-data="{ open: false }"
    @keydown.window.prevent.cmd.k="open = !open"
    @keydown.window.prevent.ctrl.k="open = !open"
    @keydown.escape.window="open = false"
>
    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-start justify-center bg-zinc-950/50 pt-24 backdrop-blur-xs">
        <div @click.outside="open = false" class="w-full max-w-lg overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-xl dark:border-zinc-800 dark:bg-zinc-900">
            <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
                <input
                    type="search"
                    wire:model.live.debounce.150ms="query"
                    placeholder="Search contacts, message transcripts, templates... (Esc to close)"
                    class="w-full bg-transparent text-xs text-zinc-900 placeholder:text-zinc-400 focus:outline-none dark:text-zinc-100"
                    autofocus
                >
            </div>

            <div class="max-h-80 space-y-3 overflow-y-auto p-4 text-xs">
                @if($contacts->isNotEmpty())
                    <div>
                        <p class="mb-1 text-[10px] font-semibold uppercase tracking-wider text-zinc-400">Contacts</p>
                        @foreach($contacts as $c)
                            <a href="{{ route('modules.contacts') }}" wire:navigate class="block rounded px-2 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800">
                                {{ $c->name ?? 'Unnamed' }} · <span class="font-mono text-zinc-500">{{ $c->phone_e164 }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif

                @if($messages->isNotEmpty())
                    <div>
                        <p class="mb-1 text-[10px] font-semibold uppercase tracking-wider text-zinc-400">Messages</p>
                        @foreach($messages as $m)
                            <a href="{{ route('modules.shared_inbox') }}" wire:navigate class="block truncate rounded px-2 py-1.5 hover:bg-zinc-100 dark:hover:bg-zinc-800">
                                <span class="rounded bg-zinc-100 px-1 font-mono text-[10px] dark:bg-zinc-800">{{ $m->origin }}</span>
                                {{ $m->body }}
                            </a>
                        @endforeach
                    </div>
                @endif

                @if($templates->isNotEmpty())
                    <div>
                        <p class="mb-1 text-[10px] font-semibold uppercase tracking-wider text-zinc-400">Templates</p>
                        @foreach($templates as $t)
                            <a href="{{ route('modules.templates') }}" wire:navigate class="block rounded px-2 py-1.5 font-mono hover:bg-zinc-100 dark:hover:bg-zinc-800">
                                {{ $t->name }} ({{ $t->status }})
                            </a>
                        @endforeach
                    </div>
                @endif

                @if(strlen(trim($query)) >= 2 && $contacts->isEmpty() && $messages->isEmpty() && $templates->isEmpty())
                    <p class="text-center text-zinc-500">No results found.</p>
                @endif
            </div>
        </div>
    </div>
</div>
