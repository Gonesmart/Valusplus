@props(['title' => 'Dashboard'])
@php($user = auth()->user())
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-zone="app" class="min-h-screen bg-slate-50">
    @include('dashboard.partials.announcement-popup')

    <!-- Topbar -->
    <header class="fixed inset-x-0 top-0 z-40 flex h-16 items-center gap-3 border-b border-slate-200 bg-white px-4 lg:px-6">
        <button type="button" class="topbar-action lg:hidden" data-sidebar-open aria-label="Open menu">
            <x-icon.menu />
        </button>

        <a href="{{ route('dashboard') }}" class="brand-mark" style="color: var(--zone-primary);">
            <img src="{{ asset('images/logo.svg') }}" alt="Logo" class="h-8 w-auto">
        </a>

        <div class="ml-auto flex items-center gap-2 sm:gap-3">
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

            <span class="balance-pill">
                <x-icon.wallet class="h-4 w-4" />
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
                    {{-- Parked links — real URLs to be supplied later. --}}
                    <a href="#" class="dropdown-item"><x-icon.telegram class="h-4 w-4 text-slate-400" /> Contact Support</a>
                    <a href="#" class="dropdown-item"><x-icon.telegram class="h-4 w-4 text-slate-400" /> Join our Channel</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="dropdown-item w-full text-rose-600"><x-icon.logout class="h-4 w-4" /> Log out</button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    <!-- Sidebar -->
    <aside class="fixed bottom-0 left-0 top-16 z-40 flex w-64 -translate-x-full flex-col border-r border-slate-200 bg-white px-3 py-4 transition-transform lg:translate-x-0"
           data-sidebar>
        <nav class="flex-1 space-y-1 overflow-y-auto">
            <div class="sidebar-heading">Dashboard</div>
            {{--
                Four direct, one-click deep links — no intermediate landing tab.
                ?tab= matches DashboardController::buildTabs()'s keys exactly
                (us1/us2/intl1/intl2), itself derived from config('providers.
                servers') — masked labels only, never a real provider name.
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
            <a href="https://t.me/YOUR_SUPPORT_CHANNEL" target="_blank" rel="noopener noreferrer" class="sidebar-link">
                <x-icon.telegram /> <span>Contact Support</span>
            </a>
            <a href="https://t.me/YOUR_SUPPORT_CHANNEL" target="_blank" rel="noopener noreferrer" class="sidebar-link">
                <x-icon.telegram /> <span>Join Telegram Group</span>
            </a>
        </nav>

        <!-- Profile footer -->
        <div class="mt-2 flex items-center gap-3 border-t border-slate-200 pt-4">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-semibold text-white" style="background-color: var(--zone-primary);">
                {{ strtoupper(substr($user->name, 0, 1)) }}
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-slate-800">{{ $user->name }}</p>
                <p class="text-xs text-slate-400">Member</p>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="topbar-action" aria-label="Log out">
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
