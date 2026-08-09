@props(['title' => 'Dashboard'])
@php($user = auth()->user())
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}, {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-zone="app" class="min-h-screen bg-slate-50">
    @include('dashboard.partials.announcement-popup')

    <!-- Topbar -->
    <header class="fixed left-0 right-0 top-0 z-40 flex h-16 items-center gap-3 border-b border-[#122f29]/5 bg-[#f1f1f0]/85 px-4 backdrop-blur lg:left-64 lg:px-6">
        <button type="button" class="topbar-action lg:hidden" data-sidebar-open aria-label="Open menu">
            <x-icon.menu />
        </button>

        <h1 class="min-w-0 flex-1 truncate text-base font-bold text-pine sm:flex-none sm:text-lg">{{ $title }}</h1>

        <div class="ml-auto flex shrink-0 items-center gap-2 sm:gap-3">
            <!-- Notification bell -->
            <div class="relative" data-dropdown>
                <button type="button" class="topbar-action" data-dropdown-toggle aria-label="Notifications">
                    <x-icon.bell />
                    <span class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-rose-500 ring-2 ring-white"></span>
                </button>
                <div class="dropdown-menu hidden w-72" data-dropdown-panel>
                    <div class="border-b border-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-900">Notifications</div>
                    <div class="px-4 py-8 text-center text-sm text-slate-400">You're all caught up.</div>
                </div>
            </div>

            <span class="balance-pill px-2.5 text-xs sm:px-3 sm:text-sm">
                <span class="hidden sm:inline-flex"><x-icon.wallet class="h-4 w-4" /></span>
                {{ \App\Support\Money::ngnFromUsd((float) $user->balance) }}
            </span>

            <!-- User dropdown -->
            <div class="relative" data-dropdown>
                <button type="button" class="flex items-center gap-2 rounded-full py-1 pl-1 pr-2 transition hover:bg-slate-100" data-dropdown-toggle>
                    <span class="flex h-8 w-8 items-center justify-center rounded-full text-sm font-semibold text-white" style="background-color: var(--zone-primary);">
                        {{ strtoupper(substr($user->name, 0, 1)) }}
                    </span>
                    <span class="hidden text-sm font-medium text-slate-700 sm:inline">{{ $user->name }}</span>
                    <x-icon.chevron-down class="hidden text-slate-400 sm:block" />
                </button>
                <div class="dropdown-menu hidden" data-dropdown-panel>
                    <div class="border-b border-slate-100 px-4 py-2.5">
                        <p class="text-sm font-semibold text-slate-900">{{ $user->name }}</p>
                        <p class="truncate text-xs text-slate-400">{{ $user->email }}</p>
                    </div>
                    <a href="{{ route('wallet.index') }}" class="dropdown-item"><x-icon.wallet class="h-4 w-4 text-slate-400" /> Wallet</a>
                    <a href="{{ route('orders.index') }}" class="dropdown-item"><x-icon.history class="h-4 w-4 text-slate-400" /> Purchase History</a>
                    <a href="{{ route('account.password.edit') }}" class="dropdown-item"><x-icon.lock class="h-4 w-4 text-slate-400" /> Change password</a>
                    <a href="{{ config('support.telegram') ?: '#' }}" @if(config('support.telegram')) target="_blank" rel="noopener noreferrer" @endif class="dropdown-item"><x-icon.telegram class="h-4 w-4 text-slate-400" /> Contact Support</a>
                    <a href="{{ config('support.channel') ?: '#' }}" @if(config('support.channel')) target="_blank" rel="noopener noreferrer" @endif class="dropdown-item"><x-icon.telegram class="h-4 w-4 text-slate-400" /> Join our Channel</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="dropdown-item w-full text-rose-600"><x-icon.logout class="h-4 w-4" /> Log out</button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    <!-- Sidebar -->
    <aside class="fixed bottom-0 left-0 top-0 z-40 flex w-64 -translate-x-full flex-col border-r border-white/10 bg-[#122f29] transition-transform lg:translate-x-0"
           data-sidebar>
        <!-- Sidebar logo header -->
        <div class="flex h-16 shrink-0 items-center gap-2.5 border-b border-white/10 px-5">
            <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-white/10">
                    <svg class="h-5 w-5 text-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s-7-6.5-7-11a7 7 0 0 1 14 0c0 4.5-7 11-7 11Z" stroke-linejoin="round"/><circle cx="12" cy="10" r="2.4" fill="currentColor" stroke="none"/></svg>
                </span>
                <span class="text-lg font-bold tracking-tight text-white">Smart<span class="text-gold">Saints</span></span>
            </a>
        </div>
        <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
            <div class="sidebar-heading">Buy a Number</div>
            {{--
                Four direct, one-click deep links, no intermediate landing tab.
                ?tab= matches DashboardController::buildTabs()'s keys exactly
                (us1/us2/intl1/intl2), itself derived from config('providers.
                servers'), masked labels only, never a real provider name.
            --}}
            @php($currentTab = request('tab', 'us1'))
            <a href="{{ route('dashboard', ['tab' => 'us1']) }}" class="sidebar-link {{ request()->routeIs('dashboard') && $currentTab === 'us1' ? 'is-active' : '' }}">
                <x-icon.device-phone /> <span>{{ config('providers.panel_labels.us1.sidebar') }}</span>
            </a>
            <a href="{{ route('dashboard', ['tab' => 'us2']) }}" class="sidebar-link {{ request()->routeIs('dashboard') && $currentTab === 'us2' ? 'is-active' : '' }}">
                <x-icon.device-phone /> <span>{{ config('providers.panel_labels.us2.sidebar') }}</span>
            </a>
            <a href="{{ route('dashboard', ['tab' => 'intl1']) }}" class="sidebar-link {{ request()->routeIs('dashboard') && $currentTab === 'intl1' ? 'is-active' : '' }}">
                <x-icon.globe /> <span>{{ config('providers.panel_labels.intl1.sidebar') }}</span>
            </a>
            <a href="{{ route('dashboard', ['tab' => 'intl2']) }}" class="sidebar-link {{ request()->routeIs('dashboard') && $currentTab === 'intl2' ? 'is-active' : '' }}">
                <x-icon.globe /> <span>{{ config('providers.panel_labels.intl2.sidebar') }}</span>
            </a>
            <a href="{{ route('wallet.index') }}" class="sidebar-link {{ request()->routeIs('wallet.*') ? 'is-active' : '' }}">
                <x-icon.wallet /> <span>Fund Wallet</span>
            </a>

            <div class="sidebar-heading">History</div>
            <a href="{{ route('orders.index') }}" class="sidebar-link {{ request()->routeIs('orders.*') ? 'is-active' : '' }}">
                <x-icon.history /> <span>Purchase History</span>
                @if (($sidebarCounts['purchases'] ?? 0) > 0)
                    <span class="sidebar-count" style="background-color: var(--zone-accent);">{{ $sidebarCounts['purchases'] }}</span>
                @endif
            </a>
            <a href="{{ route('deposits.index') }}" class="sidebar-link {{ request()->routeIs('deposits.*') ? 'is-active' : '' }}">
                <x-icon.money-bill /> <span>Deposit History</span>
                @if (($sidebarCounts['deposits'] ?? 0) > 0)
                    <span class="sidebar-count bg-rose-500">{{ $sidebarCounts['deposits'] }}</span>
                @endif
            </a>
            <a href="{{ route('transactions.index') }}" class="sidebar-link {{ request()->routeIs('transactions.*') ? 'is-active' : '' }}">
                <x-icon.calendar /> <span>Transaction History</span>
                @if (($sidebarCounts['transactions'] ?? 0) > 0)
                    <span class="sidebar-count bg-slate-400">{{ $sidebarCounts['transactions'] }}</span>
                @endif
            </a>

            <div class="sidebar-heading">Management</div>
            <a href="{{ route('services.index') }}" class="sidebar-link {{ request()->routeIs('services.*') ? 'is-active' : '' }}">
                <x-icon.cog /> <span>Services</span>
                @if (($sidebarCounts['services'] ?? 0) > 0)
                    <span class="sidebar-count bg-emerald-500">{{ $sidebarCounts['services'] }}</span>
                @endif
            </a>
            <a href="{{ config('support.telegram') ?: '#' }}" @if(config('support.telegram')) target="_blank" rel="noopener noreferrer" @endif class="sidebar-link">
                <x-icon.telegram /> <span>Contact Support</span>
            </a>
            <a href="{{ config('support.channel') ?: '#' }}" @if(config('support.channel')) target="_blank" rel="noopener noreferrer" @endif class="sidebar-link">
                <x-icon.telegram /> <span>Join Telegram Group</span>
            </a>
        </nav>

        <!-- Profile footer -->
        <div class="mx-3 mb-4 flex items-center gap-3 rounded-[var(--radius-control)] bg-white/5 px-3 py-2.5">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-semibold text-[#122f29]" style="background-color: var(--zone-primary);">
                {{ strtoupper(substr($user->name, 0, 1)) }}
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-[#f1f1f0]">{{ $user->name }}</p>
                <p class="text-xs text-[#f1f1f0]/40">Member</p>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="inline-flex h-10 w-10 items-center justify-center rounded-full text-[#f1f1f0]/50 transition hover:bg-white/10 hover:text-gold" aria-label="Log out">
                    <x-icon.logout />
                </button>
            </form>
        </div>
    </aside>

    <!-- Mobile overlay -->
    <div class="fixed inset-0 z-30 hidden bg-slate-900/40 lg:hidden" data-sidebar-overlay></div>

    <!-- Main -->
    <div class="pt-16 lg:pl-64">
        <main class="px-4 py-6 lg:px-8">
            @if (session('status'))
                <div class="mb-6 rounded-[var(--radius-control)] bg-emerald-50 px-4 py-3 text-sm text-emerald-700 ring-1 ring-inset ring-emerald-200">
                    {{ session('status') }}
                </div>
            @endif
            @if (session('error'))
                <div class="mb-6 rounded-[var(--radius-control)] bg-rose-50 px-4 py-3 text-sm text-rose-700 ring-1 ring-inset ring-rose-200">
                    {{ session('error') }}
                </div>
            @endif

            {{ $slot }}
        </main>
    </div>
</body>
</html>
