@props(['title' => 'Admin'])
@php($user = auth()->user())
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}, Admin, {{ config('app.name') }}</title>
    @include('partials.favicon')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- Admin shell: same bizthom layout as the customer dashboard (dark pine topbar
     + sidebar, light rounded canvas). This is the ONLY zone where real provider
     names may appear. --}}
<body data-zone="dashboard" class="min-h-screen bg-pine text-slate-800">
    <!-- Topbar (full-width, dark) -->
    <header class="app-topbar fixed inset-x-0 top-0 z-40 flex h-16 items-center gap-3 bg-pine px-4 lg:px-6">
        <div class="flex items-center gap-2.5 lg:w-56 lg:shrink-0">
            <button type="button" class="topbar-action lg:hidden" data-sidebar-open aria-label="Open menu">
                <x-icon.menu />
            </button>
            <a href="{{ route('admin.dashboard') }}" class="flex items-center">
                <x-brand-logo :dark="true" img-class="h-5 w-auto sm:h-7" />
            </a>
            <span class="rounded-full bg-gold px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-pine">Admin</span>
        </div>

        <div class="ml-auto flex shrink-0 items-center gap-2 sm:gap-3">
            @include('partials.notification-bell')

            <a href="{{ route('dashboard') }}" class="hidden items-center gap-1.5 rounded-full border border-white/15 px-3.5 py-2 text-sm font-medium text-white/80 transition hover:border-white/30 hover:text-white sm:inline-flex">
                <x-icon.grid class="h-4 w-4" /> View site
            </a>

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
                        <p class="truncate text-xs text-slate-400">Administrator</p>
                    </div>
                    <a href="{{ route('dashboard') }}" class="dropdown-item"><x-icon.grid class="h-4 w-4 text-slate-400" /> View site</a>
                    <a href="{{ route('account.password.edit') }}" class="dropdown-item"><x-icon.lock class="h-4 w-4 text-slate-400" /> Change password</a>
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
            <div class="sidebar-heading">SMS · Insights</div>
            <a href="{{ route('admin.dashboard') }}" class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">
                <x-icon.grid /> <span>SMS Overview</span>
            </a>
            <a href="{{ route('admin.reports.index') }}" class="sidebar-link {{ request()->routeIs('admin.reports.*') ? 'is-active' : '' }}">
                <x-icon.chart /> <span>SMS Profit &amp; Loss</span>
            </a>
            <a href="{{ route('admin.analytics.index') }}" class="sidebar-link {{ request()->routeIs('admin.analytics.index') ? 'is-active' : '' }}">
                <x-icon.chart /> <span>SMS Analytics</span>
            </a>

            <div class="sidebar-heading">SMS · Manage</div>
            <a href="{{ route('admin.rentals.index') }}" class="sidebar-link {{ request()->routeIs('admin.rentals.*') ? 'is-active' : '' }}">
                <x-icon.device-phone /> <span>SMS Rentals</span>
            </a>
            <a href="{{ route('admin.provider-performance.index') }}" class="sidebar-link {{ request()->routeIs('admin.provider-performance.*') ? 'is-active' : '' }}">
                <x-icon.chart /> <span>Provider Performance</span>
            </a>
            <a href="{{ route('admin.services.index') }}" class="sidebar-link {{ request()->routeIs('admin.services.*') ? 'is-active' : '' }}">
                <x-icon.device-phone /> <span>SMS Services</span>
            </a>

            {{-- Platform-wide: one shared wallet/ledger + user base across SMS, eSIM
                 and Marketplace, so these are NOT SMS-prefixed. --}}
            <div class="sidebar-heading">Platform</div>
            <a href="{{ route('admin.users.index') }}" class="sidebar-link {{ request()->routeIs('admin.users.*') ? 'is-active' : '' }}">
                <x-icon.users /> <span>Users</span>
            </a>
            <a href="{{ route('admin.deposits.index') }}" class="sidebar-link {{ request()->routeIs('admin.deposits.*') ? 'is-active' : '' }}">
                <x-icon.money-bill /> <span>Deposits</span>
            </a>
            <a href="{{ route('admin.transactions.index') }}" class="sidebar-link {{ request()->routeIs('admin.transactions.*') ? 'is-active' : '' }}">
                <x-icon.calendar /> <span>Transactions</span>
            </a>

            <div class="sidebar-heading">Configure</div>
            <a href="{{ route('admin.settings.edit') }}" class="sidebar-link {{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}">
                <x-icon.cog /> <span>Settings</span>
            </a>
            <a href="{{ route('admin.emails.index') }}" class="sidebar-link {{ request()->routeIs('admin.emails.*') ? 'is-active' : '' }}">
                <x-icon.envelope /> <span>Email Templates</span>
            </a>
            <a href="{{ route('admin.readiness.index') }}" class="sidebar-link {{ request()->routeIs('admin.readiness.*') ? 'is-active' : '' }}">
                <x-icon.shield-check /> <span>Launch Readiness</span>
            </a>
            <a href="{{ route('admin.announcement.edit') }}" class="sidebar-link {{ request()->routeIs('admin.announcement.*') ? 'is-active' : '' }}">
                <x-icon.bell /> <span>Announcement</span>
            </a>
            <a href="{{ route('admin.advert.edit') }}" class="sidebar-link {{ request()->routeIs('admin.advert.*') ? 'is-active' : '' }}">
                <x-icon.megaphone /> <span>Advert</span>
            </a>
            <a href="{{ route('admin.wholesale.index') }}" class="sidebar-link {{ request()->routeIs('admin.wholesale.*') ? 'is-active' : '' }}">
                <x-icon.grid /> <span>Wholesale</span>
            </a>
            <a href="{{ route('admin.newsletter.index') }}" class="sidebar-link {{ request()->routeIs('admin.newsletter.*') ? 'is-active' : '' }}">
                <x-icon.users /> <span>Newsletter</span>
            </a>
            <a href="{{ route('admin.api-clients.index') }}" class="sidebar-link {{ request()->routeIs('admin.api-clients.*') ? 'is-active' : '' }}">
                <x-icon.key /> <span>API Clients</span>
            </a>

            <div class="sidebar-heading">eSIM</div>
            <a href="{{ route('admin.esim.providers.index') }}" class="sidebar-link {{ request()->routeIs('admin.esim.providers.*') ? 'is-active' : '' }}">
                <x-icon.globe /> <span>eSIM Providers</span>
            </a>
            <a href="{{ route('admin.esim.plans.index') }}" class="sidebar-link {{ request()->routeIs('admin.esim.plans.*') ? 'is-active' : '' }}">
                <x-icon.device-phone /> <span>eSIM Plans</span>
            </a>
            <a href="{{ route('admin.esim.orders.index') }}" class="sidebar-link {{ request()->routeIs('admin.esim.orders.*') ? 'is-active' : '' }}">
                <x-icon.history /> <span>eSIM Orders</span>
            </a>
            <a href="{{ route('admin.analytics.esim') }}" class="sidebar-link {{ request()->routeIs('admin.analytics.esim') ? 'is-active' : '' }}">
                <x-icon.chart /> <span>eSIM Analytics</span>
            </a>

            <div class="sidebar-heading">Marketplace</div>
            <a href="{{ route('admin.vendors.applications') }}" class="sidebar-link {{ request()->routeIs('admin.vendors.applications') || request()->routeIs('admin.vendors.approve') || request()->routeIs('admin.vendors.reject') ? 'is-active' : '' }}">
                <x-icon.users /> <span>Vendor Applications</span>
                @if (($adminSidebarCounts['vendorApplications'] ?? 0) > 0)
                    <span class="sidebar-count bg-gold text-pine">{{ $adminSidebarCounts['vendorApplications'] }}</span>
                @endif
            </a>
            <a href="{{ route('admin.marketplace.products.index') }}" class="sidebar-link {{ request()->routeIs('admin.marketplace.products.*') ? 'is-active' : '' }}">
                <x-icon.grid /> <span>Products</span>
                @if (($adminSidebarCounts['pendingProducts'] ?? 0) > 0)
                    <span class="sidebar-count bg-amber-500 text-white">{{ $adminSidebarCounts['pendingProducts'] }}</span>
                @endif
            </a>
            <a href="{{ route('admin.marketplace.orders.index') }}" class="sidebar-link {{ request()->routeIs('admin.marketplace.orders.*') ? 'is-active' : '' }}">
                <x-icon.grid /> <span>Orders</span>
            </a>
            <a href="{{ route('admin.vendors.index') }}" class="sidebar-link {{ request()->routeIs('admin.vendors.index') || request()->routeIs('admin.vendors.edit') ? 'is-active' : '' }}">
                <x-icon.users /> <span>Vendors</span>
            </a>
            <a href="{{ route('admin.marketplace.categories.index') }}" class="sidebar-link {{ request()->routeIs('admin.marketplace.categories.*') ? 'is-active' : '' }}">
                <x-icon.grid /> <span>Categories</span>
            </a>
            <a href="{{ route('admin.marketplace.disputes.index') }}" class="sidebar-link {{ request()->routeIs('admin.marketplace.disputes.*') ? 'is-active' : '' }}">
                <x-icon.shield-check /> <span>Disputes</span>
            </a>
            <a href="{{ route('admin.marketplace.payouts.index') }}" class="sidebar-link {{ request()->routeIs('admin.marketplace.payouts.*') ? 'is-active' : '' }}">
                <x-icon.money-bill /> <span>Payouts</span>
            </a>
            <a href="{{ route('admin.analytics.marketplace') }}" class="sidebar-link {{ request()->routeIs('admin.analytics.marketplace') ? 'is-active' : '' }}">
                <x-icon.chart /> <span>Marketplace Analytics</span>
            </a>
            <a href="{{ route('account.password.edit') }}" class="sidebar-link {{ request()->routeIs('account.password.*') ? 'is-active' : '' }}">
                <x-icon.lock /> <span>Change Password</span>
            </a>
        </nav>

        <div class="mx-3 mb-4 flex items-center gap-3 rounded-[var(--radius-control)] bg-white/[0.06] px-3 py-3">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gold text-sm font-semibold text-pine">
                {{ strtoupper(substr($user->name, 0, 1)) }}
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold text-cream">{{ $user->name }}</p>
                <p class="text-xs text-cream/50">Administrator</p>
            </div>
        </div>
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
