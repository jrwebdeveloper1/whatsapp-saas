<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name', 'WhatsApp SaaS') }}</title>
    <script>
        (function () {
            const theme = localStorage.getItem('theme');
            if (theme === 'dark' || (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="h-full bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100 selection:bg-zinc-900 selection:text-white dark:selection:bg-zinc-100 dark:selection:text-zinc-900">
    @php
        $tenantContext = app(\App\Services\TenantContext::class);
        $currentTenant = $tenantContext->getTenant();
        $user = auth()->user();
        $role = $user?->roleForTenant($currentTenant);
    @endphp

    <div
        x-data="{
            collapsed: localStorage.getItem('sidebar_collapsed') === 'true',
            mobileOpen: false,
            dark: document.documentElement.classList.contains('dark'),
            toggleSidebar() {
                this.collapsed = !this.collapsed;
                localStorage.setItem('sidebar_collapsed', this.collapsed);
            },
            toggleTheme() {
                this.dark = !this.dark;
                document.documentElement.classList.toggle('dark', this.dark);
                localStorage.setItem('theme', this.dark ? 'dark' : 'light');
            }
        }"
        class="flex h-full min-h-screen"
    >
        <!-- Mobile backdrop -->
        <div
            x-show="mobileOpen"
            x-transition.opacity
            @click="mobileOpen = false"
            class="fixed inset-0 z-30 bg-zinc-950/40 backdrop-blur-xs lg:hidden"
            x-cloak
        ></div>

        <!-- Sidebar -->
        <aside
            :class="[
                collapsed ? 'lg:w-16' : 'lg:w-64',
                mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
            ]"
            class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-zinc-200 bg-white transition-all duration-200 dark:border-zinc-800 dark:bg-zinc-900 lg:static"
        >
            <!-- Brand & Collapse -->
            <div class="flex h-14 items-center justify-between border-b border-zinc-200 px-3.5 dark:border-zinc-800">
                <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2.5 overflow-hidden">
                    <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-zinc-900 text-xs font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900">
                        W
                    </div>
                    <span x-show="!collapsed" class="truncate text-sm font-semibold tracking-tight">
                        PulseWA
                    </span>
                </a>
                <button
                    type="button"
                    @click="toggleSidebar()"
                    class="hidden rounded-md p-1.5 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100 lg:inline-flex"
                    title="Toggle sidebar"
                >
                    <svg class="h-4 w-4 transition-transform" :class="collapsed ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" />
                    </svg>
                </button>
            </div>

            <!-- Active Workspace -->
            @if($currentTenant)
                <div class="border-b border-zinc-200 px-3 py-2.5 dark:border-zinc-800">
                    <div class="flex items-center gap-2.5 rounded-md px-1.5 py-1">
                        <div class="flex h-6 w-6 shrink-0 items-center justify-center rounded bg-zinc-100 text-[11px] font-medium text-zinc-700 ring-1 ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:ring-zinc-700">
                            {{ strtoupper(substr($currentTenant->name, 0, 2)) }}
                        </div>
                        <div x-show="!collapsed" class="min-w-0 flex-1">
                            <p class="truncate text-xs font-medium text-zinc-900 dark:text-zinc-100">{{ $currentTenant->name }}</p>
                            <p class="truncate text-[11px] text-zinc-500 dark:text-zinc-400">{{ $role?->label() ?? 'Member' }}</p>
                        </div>
                    </div>
                    @if($user && ($user->isSuperAdmin() || $user->tenants()->count() > 1))
                        <form x-show="!collapsed" method="POST" action="{{ route('tenant.switch') }}" class="mt-2">
                            @csrf
                            <select
                                name="tenant_id"
                                onchange="this.form.submit()"
                                class="w-full rounded-md border border-zinc-200 bg-zinc-50 px-2 py-1 text-xs text-zinc-700 focus:border-zinc-400 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                            >
                                @foreach(($user->isSuperAdmin() ? \App\Models\Tenant::all() : $user->tenants) as $t)
                                    <option value="{{ $t->id }}" @selected($t->id === $currentTenant->id)>
                                        {{ $t->name }}
                                    </option>
                                @endforeach
                            </select>
                        </form>
                    @endif
                </div>
            @endif

            <!-- Navigation -->
            <nav class="flex-1 space-y-1 overflow-y-auto px-2.5 py-3 text-[13px]">
                <a
                    href="{{ route('dashboard') }}"
                    wire:navigate
                    class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 font-medium transition-colors {{ request()->routeIs('dashboard') ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' : 'text-zinc-600 hover:bg-zinc-100/70 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/60 dark:hover:text-zinc-100' }}"
                >
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
                    </svg>
                    <span x-show="!collapsed" class="truncate">Overview</span>
                </a>

                <div x-show="!collapsed" class="px-2.5 pt-4 pb-1 text-[11px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">
                    Workspace Modules
                </div>

                @php
                    $navModules = [
                        'shared_inbox' => 'Shared Inbox',
                        'contacts' => 'Contacts',
                        'campaigns' => 'Campaigns',
                        'templates' => 'Templates',
                        'chatbot' => 'Chatbot',
                        'flows_commerce' => 'Flows & Commerce',
                        'ai_assistant' => 'AI Assistant',
                        'reports' => 'Reports',
                        'coexistence' => 'Coexistence',
                        'public_api' => 'Public API',
                        'billing_invoicing' => 'Billing',
                        'white_label' => 'White-Label',
                    ];
                @endphp

                @foreach($navModules as $moduleKey => $moduleLabel)
                    @module($moduleKey)
                        <a
                            href="{{ route('modules.' . $moduleKey) }}"
                            wire:navigate
                            class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 font-medium transition-colors {{ request()->routeIs('modules.' . $moduleKey) ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' : 'text-zinc-600 hover:bg-zinc-100/70 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/60 dark:hover:text-zinc-100' }}"
                        >
                            <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-500"></span>
                            <span x-show="!collapsed" class="truncate">{{ $moduleLabel }}</span>
                        </a>
                    @endmodule
                @endforeach

                <div x-show="!collapsed" class="px-2.5 pt-4 pb-1 text-[11px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">
                    Administration
                </div>

                <a
                    href="{{ route('settings.modules') }}"
                    wire:navigate
                    class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 font-medium transition-colors {{ request()->routeIs('settings.modules') ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' : 'text-zinc-600 hover:bg-zinc-100/70 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/60 dark:hover:text-zinc-100' }}"
                >
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 11-3 0m3 0a1.5 1.5 0 10-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 01-3 0m3 0a1.5 1.5 0 00-3 0m-9.75 0h9.75" />
                    </svg>
                    <span x-show="!collapsed" class="truncate">Tenant Modules</span>
                </a>

                <a
                    href="{{ route('settings.whatsapp') }}"
                    wire:navigate
                    class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 font-medium transition-colors {{ request()->routeIs('settings.whatsapp') ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' : 'text-zinc-600 hover:bg-zinc-100/70 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/60 dark:hover:text-zinc-100' }}"
                >
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 011.242 7.244l-4.5 4.5a4.5 4.5 0 01-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 00-6.364-6.364l-4.5 4.5a4.5 4.5 0 001.242 7.244" />
                    </svg>
                    <span x-show="!collapsed" class="truncate">WhatsApp Connections</span>
                </a>

                @if($user?->isSuperAdmin())
                    <a
                        href="{{ route('admin.tenants') }}"
                        wire:navigate
                        class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 font-medium transition-colors {{ request()->routeIs('admin.tenants') ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' : 'text-zinc-600 hover:bg-zinc-100/70 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/60 dark:hover:text-zinc-100' }}"
                    >
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" />
                        </svg>
                        <span x-show="!collapsed" class="truncate">Customers</span>
                    </a>

                    <a
                        href="{{ route('super-admin.modules') }}"
                        wire:navigate
                        class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 font-medium transition-colors {{ request()->routeIs('super-admin.modules') ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' : 'text-zinc-600 hover:bg-zinc-100/70 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/60 dark:hover:text-zinc-100' }}"
                    >
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                        </svg>
                        <span x-show="!collapsed" class="truncate">Super Admin</span>
                    </a>

                    <a
                        href="{{ route('super-admin.failed-webhooks') }}"
                        wire:navigate
                        class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 font-medium transition-colors {{ request()->routeIs('super-admin.failed-webhooks') ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' : 'text-zinc-600 hover:bg-zinc-100/70 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/60 dark:hover:text-zinc-100' }}"
                    >
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                        </svg>
                        <span x-show="!collapsed" class="truncate">Failed Webhooks</span>
                    </a>

                    <a
                        href="{{ route('super-admin.rate-cards') }}"
                        wire:navigate
                        class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 font-medium transition-colors {{ request()->routeIs('super-admin.rate-cards') ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' : 'text-zinc-600 hover:bg-zinc-100/70 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/60 dark:hover:text-zinc-100' }}"
                    >
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
                        </svg>
                        <span x-show="!collapsed" class="truncate">Rate Cards</span>
                    </a>

                    <a
                        href="{{ route('admin.settings') }}"
                        wire:navigate
                        class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 font-medium transition-colors {{ request()->routeIs('admin.settings') ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' : 'text-zinc-600 hover:bg-zinc-100/70 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/60 dark:hover:text-zinc-100' }}"
                    >
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <span x-show="!collapsed" class="truncate">System Settings</span>
                    </a>
                @endif
            </nav>
        </aside>

        <!-- Main Column -->
        <div class="flex min-w-0 flex-1 flex-col">
            @if(session()->has('impersonator_id'))
                <div class="sticky top-0 z-30 flex items-center justify-between gap-3 bg-amber-500 px-4 py-2 text-xs font-medium text-zinc-950">
                    <span>Impersonating <strong>{{ $currentTenant?->name ?? 'Customer' }}</strong></span>
                    <form method="POST" action="{{ route('admin.impersonation.exit') }}">
                        @csrf
                        <button type="submit" class="rounded bg-zinc-950 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-zinc-800">
                            Exit Impersonation
                        </button>
                    </form>
                </div>
            @endif
            <!-- Top Header -->
            <header class="sticky top-0 z-20 flex h-14 items-center justify-between border-b border-zinc-200 bg-white/80 px-4 backdrop-blur-md dark:border-zinc-800 dark:bg-zinc-900/80 sm:px-6">
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        @click="mobileOpen = true"
                        class="rounded-md p-1.5 text-zinc-500 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-800 lg:hidden"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                        </svg>
                    </button>
                    <h1 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">
                        {{ $header ?? 'Dashboard' }}
                    </h1>
                </div>

                <div class="flex items-center gap-2">
                    @if($currentTenant)
                        @php
                            $tenantWabas = \App\Models\WabaAccount::forTenant($currentTenant)->where('is_active', true)->get();
                            $activeWabaId = $tenantContext->wabaAccountId();
                        @endphp
                        @if($tenantWabas->count() > 1)
                            <form method="POST" action="{{ route('waba.switch') }}">
                                @csrf
                                <select name="waba_account_id" onchange="this.form.submit()" class="rounded-md border border-zinc-200 bg-white px-2 py-1 text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200">
                                    <option value="">All Numbers</option>
                                    @foreach($tenantWabas as $waba)
                                        <option value="{{ $waba->id }}" @selected($activeWabaId === $waba->id)>{{ $waba->display_phone ?? $waba->phone_number_id }}</option>
                                    @endforeach
                                </select>
                            </form>
                        @endif
                    @endif
                    <!-- Dark/Light Mode Toggle -->
                    <button
                        type="button"
                        @click="toggleTheme()"
                        class="rounded-md border border-zinc-200 bg-white p-1.5 text-zinc-600 transition-colors hover:bg-zinc-50 hover:text-zinc-900 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                        title="Toggle color theme"
                    >
                        <svg x-show="!dark" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                        </svg>
                        <svg x-show="dark" x-cloak class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                        </svg>
                    </button>

                    <!-- User Menu -->
                    @if($user)
                        <div class="flex items-center gap-2 border-l border-zinc-200 pl-3 dark:border-zinc-800">
                            <div class="hidden text-right sm:block">
                                <p class="text-xs font-medium text-zinc-900 dark:text-zinc-100">{{ $user->name }}</p>
                                <p class="text-[11px] text-zinc-500 dark:text-zinc-400">{{ $user->email }}</p>
                            </div>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button
                                    type="submit"
                                    class="rounded-md border border-zinc-200 px-2.5 py-1 text-xs font-medium text-zinc-600 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:border-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                                >
                                    Sign out
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </header>

            <!-- Page Content -->
            <main class="flex-1 p-4 sm:p-6 lg:p-8">
                <div class="mx-auto max-w-6xl">
                    @if($currentTenant && \App\Models\WabaAccount::forTenant($currentTenant)->where('token_expired', true)->exists())
                        <div class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800 dark:border-rose-900/50 dark:bg-rose-950/30 dark:text-rose-200">
                            <span><strong>WhatsApp Token Expired (Error 190):</strong> Scheduled/running campaigns have been paused. Reconnect your WABA account to resume.</span>
                            <a href="{{ route('settings.whatsapp') }}" wire:navigate class="shrink-0 rounded-lg bg-rose-600 px-3 py-1.5 font-semibold text-white hover:bg-rose-500">Reconnect WhatsApp</a>
                        </div>
                    @endif
                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>

    <!-- Cmd+K Global Search -->
    @auth
        <livewire:global-search />
    @endauth

    <!-- Toast Notifications -->
    <div
        x-data="{
            toasts: [],
            add(detail) {
                const id = Date.now() + Math.random();
                const payload = Array.isArray(detail) ? detail[0] : detail;
                this.toasts.push({
                    id,
                    title: payload.title || 'Notification',
                    message: payload.message || '',
                    type: payload.type || 'success'
                });
                setTimeout(() => this.remove(id), 4000);
            },
            remove(id) {
                this.toasts = this.toasts.filter(t => t.id !== id);
            }
        }"
        @toast.window="add($event.detail)"
        class="fixed right-4 bottom-4 z-50 flex w-80 flex-col gap-2"
    >
        <template x-for="toast in toasts" :key="toast.id">
            <div
                x-transition
                class="flex items-start gap-3 rounded-lg border border-zinc-200 bg-white p-3.5 shadow-lg dark:border-zinc-800 dark:bg-zinc-900"
            >
                <span
                    class="mt-1 h-2 w-2 shrink-0 rounded-full"
                    :class="toast.type === 'error' ? 'bg-rose-500' : (toast.type === 'warning' ? 'bg-amber-500' : 'bg-emerald-500')"
                ></span>
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-semibold text-zinc-900 dark:text-zinc-100" x-text="toast.title"></p>
                    <p x-show="toast.message" class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400" x-text="toast.message"></p>
                </div>
                <button @click="remove(toast.id)" class="text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </template>
    </div>

    @livewireScripts
</body>
</html>
