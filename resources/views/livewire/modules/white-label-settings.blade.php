<div class="space-y-6">
    <div class="border-b border-zinc-200 pb-5 dark:border-zinc-800">
        <h2 class="text-lg font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Agency White-Label Branding</h2>
        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
            Configure custom CNAME domain, agency logo/favicon, and tenant-level SMTP MAIL_FROM overrides.
        </p>
    </div>

    <form wire:submit="save" class="grid gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900 sm:grid-cols-2">
        <div>
            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Custom CNAME Domain</label>
            <input type="text" wire:model="domain" placeholder="app.agency-domain.com" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
        </div>
        <div>
            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Brand Name</label>
            <input type="text" wire:model="brandName" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
        </div>
        <div>
            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Logo URL</label>
            <input type="url" wire:model="logoUrl" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
        </div>
        <div>
            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Favicon URL</label>
            <input type="url" wire:model="faviconUrl" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
        </div>
        <div>
            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">SMTP MAIL_FROM Address</label>
            <input type="email" wire:model="mailFromAddress" placeholder="support@agency-domain.com" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
        </div>
        <div>
            <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">SMTP MAIL_FROM Name</label>
            <input type="text" wire:model="mailFromName" class="mt-1 w-full rounded-lg border border-zinc-200 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-950">
        </div>
        <div class="sm:col-span-2">
            <button type="submit" class="rounded-lg bg-zinc-900 px-4 py-2 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">Save White-Label Settings</button>
        </div>
    </form>
</div>
