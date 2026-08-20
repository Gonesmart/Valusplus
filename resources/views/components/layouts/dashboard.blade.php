@props(['title' => 'Dashboard'])
@php($user = auth()->user())
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}, {{ config('app.name') }}</title>
    @include('partials.favicon')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.tiktok-pixel')
    @include('partials.snapchat-pixel')
</head>
{{-- App shell: dark pine topbar + sidebar, with the content in a light rounded
     canvas nested into the bottom-right (bizthom-style layout, Valusplus brand). --}}
<body data-zone="app" class="min-h-screen bg-pine text-slate-800">
    @include('dashboard.partials.announcement-popup')

    <!-- Topbar (full-width, dark) -->
    <header class="app-topbar fixed inset-x-0 top-0 z-40 flex h-16 items-center gap-3 bg-pine px-4 lg:px-6">
        <div class="flex items-center gap-2 lg:w-56 lg:shrink-0">
            <button type="button" class="topbar-action lg:hidden" data-sidebar-open aria-label="Open menu">
                <x-icon.menu />
            </button>
            <a href="{{ route('dashboard') }}" class="flex items-center">
                <x-brand-logo :dark="true" img-class="h-5 w-auto sm:h-7" />
            </a>
        </div>

        <div class="ml-auto flex shrink-0 items-center gap-2 sm:gap-3">
            <a href="{{ route('wallet.index') }}" class="hidden items-center gap-1.5 rounded-full bg-gold px-3.5 py-2 text-sm font-semibold text-pine transition hover:bg-gold-bright focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold sm:inline-flex">
                <x-icon.plus class="h-4 w-4" /> Fund
            </a>

            <span class="balance-pill px-2.5 text-xs sm:px-3 sm:text-sm">
                <span class="hidden sm:inline-flex"><x-icon.wallet class="h-4 w-4" /></span>
                {{ \App\Support\Money::ngnFromUsd((float) $user->balance) }}
            </span>

            @include('partials.notification-bell')

            <!-- User dropdown -->
            <div class="relative" data-dropdown>
                <button type="button" class="flex items-center gap-2 rounded-full py-1 pl-1 pr-2.5 transition hover:bg-white/10 sm:pr-1.5" data-dropdown-toggle>
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-gold text-sm font-semibold text-pine">
                        {{ strtoupper(substr($user->name, 0, 1)) }}
                    </span>
                    <span class="hidden text-white/50 sm:block"><x-icon.chevron-down /></span>
                </button>
                <div class="dropdown-menu hidden" data-dropdown-panel>
                    <div class="border-b border-slate-100 px-4 py-2.5">
                        <p class="text-sm font-semibold text-slate-900">{{ $user->name }}</p>
                        <p class="truncate text-xs text-slate-400">{{ $user->email }}</p>
                    </div>
                    <a href="{{ route('wallet.index') }}" class="dropdown-item"><x-icon.wallet class="h-4 w-4 text-slate-400" /> Wallet</a>
                    <a href="{{ route('orders.index') }}" class="dropdown-item" data-no-prefetch><x-icon.history class="h-4 w-4 text-slate-400" /> Purchase History</a>
                    <a href="{{ route('account.password.edit') }}" class="dropdown-item"><x-icon.lock class="h-4 w-4 text-slate-400" /> Change password</a>
                    <a href="{{ config('support.telegram') ?: '#' }}" @if(config('support.telegram')) target="_blank" rel="noopener noreferrer" @endif class="dropdown-item"><x-icon.telegram class="h-4 w-4 text-slate-400" /> Contact Support</a>
                    @if (config('support.community'))
                        <a href="{{ config('support.community') }}" target="_blank" rel="noopener noreferrer" class="dropdown-item"><x-icon.users class="h-4 w-4 text-slate-400" /> Community</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="dropdown-item w-full text-rose-600"><x-icon.logout class="h-4 w-4" /> Log out</button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    <!-- Sidebar -->
    <aside class="fixed bottom-0 left-0 top-16 z-40 flex w-64 -translate-x-full flex-col bg-[#0c1f19] shadow-2xl transition-transform lg:translate-x-0 lg:bg-pine lg:shadow-none" data-sidebar>
        <button type="button" data-sidebar-close aria-label="Close menu"
                class="absolute right-3 top-3 flex h-9 w-9 items-center justify-center rounded-full text-cream/70 transition hover:bg-white/10 hover:text-cream lg:hidden">
            <x-icon.close />
        </button>
        <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-5">
            <div class="sidebar-heading">Store</div>
            <a href="{{ route('dashboard') }}" class="sidebar-link {{ request()->routeIs('dashboard') ? 'is-active' : '' }}">
                <x-icon.bolt /> <span>Buy a Number</span>
            </a>
            @if (config('esim.feature_enabled'))
                @php($esimComingSoon = (bool) (int) \App\Models\Setting::get('esim_coming_soon', 0) && ! auth()->user()?->isAdmin())
                @if ($esimComingSoon)
                    <span class="sidebar-link cursor-not-allowed opacity-60" aria-disabled="true" title="eSIM is coming soon">
                        <x-icon.globe /> <span>Buy eSIM</span>
                        <span class="sidebar-count bg-gold/90 text-pine text-[9px] font-medium uppercase leading-none tracking-wide">Coming soon</span>
                    </span>
                    <span class="sidebar-link cursor-not-allowed opacity-60" aria-disabled="true" title="eSIM is coming soon">
                        <x-icon.device-phone /> <span>My eSIMs</span>
                        <span class="sidebar-count bg-gold/90 text-pine text-[9px] font-medium uppercase leading-none tracking-wide">Coming soon</span>
                    </span>
                @else
                    <a href="{{ route('esim.index') }}" class="sidebar-link {{ request()->routeIs('esim.index') || request()->routeIs('esim.show') ? 'is-active' : '' }}">
                        <x-icon.globe /> <span>Buy eSIM</span>
                    </a>
                    <a href="{{ route('esim.orders.index') }}" class="sidebar-link {{ request()->routeIs('esim.orders.*') ? 'is-active' : '' }}">
                        <x-icon.device-phone /> <span>My eSIMs</span>
                    </a>
                @endif
            @endif
            @if (config('marketplace.feature_enabled'))
                <a href="{{ route('marketplace.index') }}" class="sidebar-link {{ request()->routeIs('marketplace.index') || request()->routeIs('marketplace.show') ? 'is-active' : '' }}">
                    <x-icon.grid /> <span>Marketplace</span>
                </a>
            @endif
            <a href="{{ route('wallet.index') }}" class="sidebar-link {{ request()->routeIs('wallet.*') ? 'is-active' : '' }}">
                <x-icon.wallet /> <span>Fund Wallet</span>
            </a>

            <div class="sidebar-heading">History</div>
            @if (config('marketplace.feature_enabled'))
                <a href="{{ route('marketplace.purchases.index') }}" class="sidebar-link {{ request()->routeIs('marketplace.purchases.*') ? 'is-active' : '' }}">
                    <x-icon.grid /> <span>My Purchases</span>
                </a>
            @endif
            <a href="{{ route('orders.index') }}" class="sidebar-link {{ request()->routeIs('orders.*') ? 'is-active' : '' }}" data-no-prefetch>
                <x-icon.history /> <span>Purchase History</span>
                @if (($sidebarCounts['purchases'] ?? 0) > 0)
                    <span class="sidebar-count bg-gold text-pine">{{ $sidebarCounts['purchases'] }}</span>
                @endif
            </a>
            <a href="{{ route('deposits.index') }}" class="sidebar-link {{ request()->routeIs('deposits.*') ? 'is-active' : '' }}" data-no-prefetch>
                <x-icon.money-bill /> <span>Deposit History</span>
                @if (($sidebarCounts['deposits'] ?? 0) > 0)
                    <span class="sidebar-count bg-rose-500">{{ $sidebarCounts['deposits'] }}</span>
                @endif
            </a>
            <a href="{{ route('transactions.index') }}" class="sidebar-link {{ request()->routeIs('transactions.*') ? 'is-active' : '' }}" data-no-prefetch>
                <x-icon.calendar /> <span>Transaction History</span>
                @if (($sidebarCounts['transactions'] ?? 0) > 0)
                    <span class="sidebar-count bg-white/20 text-white">{{ $sidebarCounts['transactions'] }}</span>
                @endif
            </a>

            <div class="sidebar-heading">Management</div>
            <a href="{{ route('services.index') }}" class="sidebar-link {{ request()->routeIs('services.*') ? 'is-active' : '' }}">
                <x-icon.cog /> <span>Services</span>
            </a>
            <a href="{{ route('account.api-keys.index') }}" class="sidebar-link {{ request()->routeIs('account.api-keys.*') ? 'is-active' : '' }}">
                <x-icon.key /> <span>API Keys</span>
            </a>
            @if (config('marketplace.feature_enabled'))
                @if (auth()->user()->isVendor())
                    <a href="{{ route('vendor.dashboard') }}" class="sidebar-link {{ request()->routeIs('vendor.dashboard') ? 'is-active' : '' }}">
                        <x-icon.grid /> <span>Vendor Dashboard</span>
                    </a>
                    <a href="{{ route('vendor.products.index') }}" class="sidebar-link {{ request()->routeIs('vendor.products.*') ? 'is-active' : '' }}">
                        <x-icon.device-phone /> <span>My Products</span>
                    </a>
                    <a href="{{ route('vendor.sales') }}" class="sidebar-link {{ request()->routeIs('vendor.sales') ? 'is-active' : '' }}">
                        <x-icon.money-bill /> <span>Sales</span>
                    </a>
                    <a href="{{ route('vendor.payouts.index') }}" class="sidebar-link {{ request()->routeIs('vendor.payouts.*') ? 'is-active' : '' }}">
                        <x-icon.wallet /> <span>Payouts</span>
                    </a>
                    <a href="{{ route('vendor.disputes.index') }}" class="sidebar-link {{ request()->routeIs('vendor.disputes.*') ? 'is-active' : '' }}">
                        <x-icon.shield-check /> <span>Disputes</span>
                    </a>
                    <a href="{{ route('vendor.profile.edit') }}" class="sidebar-link {{ request()->routeIs('vendor.profile.*') ? 'is-active' : '' }}">
                        <x-icon.users /> <span>Vendor Profile</span>
                    </a>
                @else
                    <a href="{{ route('vendor.apply') }}" class="sidebar-link {{ request()->routeIs('vendor.apply') ? 'is-active' : '' }}">
                        <x-icon.grid /> <span>Become a Vendor</span>
                    </a>
                @endif
            @endif
            <a href="{{ route('account.password.edit') }}" class="sidebar-link {{ request()->routeIs('account.password.*') ? 'is-active' : '' }}">
                <x-icon.lock /> <span>Change Password</span>
            </a>
        </nav>

        <!-- Highlighted support card -->
        <a href="{{ config('support.telegram') ?: '#' }}" @if(config('support.telegram')) target="_blank" rel="noopener noreferrer" @endif
           class="group mx-3 mb-4 flex items-center gap-3 rounded-[var(--radius-control)] bg-gold/15 px-3 py-3 ring-1 ring-inset ring-gold/20 transition hover:bg-gold/20">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gold text-pine">
                <x-icon.headset class="h-5 w-5" />
            </span>
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold text-cream">Need help?</span>
                <span class="block text-xs text-cream/50">Chat with support</span>
            </span>
            <x-icon.chevron-down class="-rotate-90 text-cream/40" />
        </a>
    </aside>

    <!-- Mobile overlay -->
    <div class="fixed inset-0 z-30 hidden bg-pine/50 lg:hidden" data-sidebar-overlay></div>

    <!-- Main light canvas -->
    <div class="pt-16 lg:pl-64">
        <div class="min-h-[calc(100vh-4rem)] lg:rounded-tl-[1.75rem]"
             style="background-color: #e7e7e3; background-image: radial-gradient(1100px 380px at 50% -140px, rgba(163,136,87,0.10), transparent 70%);">
            <main class="px-4 py-6 lg:px-8 lg:py-8">
                @if (session('status'))
                    <div class="mb-6 flex items-start gap-2.5 rounded-[var(--radius-control)] bg-emerald-50 px-4 py-3 text-sm text-emerald-700 ring-1 ring-inset ring-emerald-200">
                        <x-icon.check-circle class="mt-0.5 h-4 w-4 shrink-0" /> <span>{{ session('status') }}</span>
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
    </div>
</body>
</html>
