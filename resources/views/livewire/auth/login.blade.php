<div class="sm:mx-auto sm:w-full sm:max-w-md">
    <div class="mb-6 flex items-center justify-center gap-2.5">
        <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-zinc-900 text-sm font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">
            W
        </div>
        <span class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">PulseWA</span>
    </div>

    <div class="rounded-xl border border-zinc-200 bg-white p-6 shadow-xs dark:border-zinc-800 dark:bg-zinc-900 sm:p-8">
        <div class="mb-6">
            <h2 class="text-base font-semibold text-zinc-900 dark:text-zinc-100">Sign in to your workspace</h2>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Multi-tenant WhatsApp Cloud &amp; Coexistence SaaS</p>
        </div>

        <form wire:submit="authenticate" class="space-y-4">
            <div>
                <label for="email" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Email address</label>
                <input
                    id="email"
                    type="email"
                    wire:model="email"
                    required
                    autofocus
                    placeholder="you@company.com"
                    class="mt-1.5 block w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-900 focus:bg-white focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-100 dark:focus:border-zinc-400"
                >
                @error('email')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Password</label>
                <input
                    id="password"
                    type="password"
                    wire:model="password"
                    required
                    class="mt-1.5 block w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-900 focus:border-zinc-900 focus:bg-white focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-100 dark:focus:border-zinc-400"
                >
                @error('password')
                    <p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-between">
                <label class="flex items-center gap-2 text-xs text-zinc-600 dark:text-zinc-400">
                    <input type="checkbox" wire:model="remember" class="rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900 dark:border-zinc-700 dark:bg-zinc-800">
                    Keep me signed in
                </label>
            </div>

            <button
                type="submit"
                class="flex w-full items-center justify-center rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-zinc-800 disabled:opacity-50 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-200"
                wire:loading.attr="disabled"
            >
                <span wire:loading.remove>Sign in</span>
                <span wire:loading>Signing in...</span>
            </button>
        </form>

        @if(app()->environment(['local', 'testing']))
            <div class="mt-6 border-t border-zinc-200 pt-5 dark:border-zinc-800">
                <p class="mb-2.5 text-[11px] font-medium uppercase tracking-wider text-zinc-400">Quick Demo Access</p>
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" wire:click="quickLogin('superadmin@saas.test')" class="rounded-md border border-zinc-200 px-2.5 py-1.5 text-left text-xs transition-colors hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800">
                        <span class="block font-medium text-zinc-900 dark:text-zinc-100">Super Admin</span>
                        <span class="block text-[10px] text-zinc-500">Global platform</span>
                    </button>
                    <button type="button" wire:click="quickLogin('owner@acme.test')" class="rounded-md border border-zinc-200 px-2.5 py-1.5 text-left text-xs transition-colors hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800">
                        <span class="block font-medium text-zinc-900 dark:text-zinc-100">Acme Owner</span>
                        <span class="block text-[10px] text-zinc-500">tenant_owner</span>
                    </button>
                    <button type="button" wire:click="quickLogin('agent@acme.test')" class="rounded-md border border-zinc-200 px-2.5 py-1.5 text-left text-xs transition-colors hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800">
                        <span class="block font-medium text-zinc-900 dark:text-zinc-100">Acme Agent</span>
                        <span class="block text-[10px] text-zinc-500">agent (read-only)</span>
                    </button>
                    <button type="button" wire:click="quickLogin('owner@nova.test')" class="rounded-md border border-zinc-200 px-2.5 py-1.5 text-left text-xs transition-colors hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800">
                        <span class="block font-medium text-zinc-900 dark:text-zinc-100">Nova Owner</span>
                        <span class="block text-[10px] text-zinc-500">Isolated tenant</span>
                    </button>
                </div>
            </div>
        @endif
    </div>
</div>
