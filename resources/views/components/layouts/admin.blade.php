@props(['title' => 'Admin'])
@php($user = auth()->user())
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}, Admin, {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-zone="dashboard" class="min-h-screen bg-slate-50">
    <!-- Topbar -->
    <header class="fixed inset-x-0 top-0 z-40 flex h-16 items-center gap-3 border-b border-slate-200 bg-white px-4 lg:px-6">
        <button type="button" class="topbar-action lg:hidden" data-sidebar-open aria-label="Open menu">
            <x-icon.menu />
        </button>

        <a href="{{ route('admin.dashboard') }}" class="brand-mark" style="color: var(--zone-primary);">
            <img src="{{ asset('images/logo.svg') }}" alt="Logo" class="h-8 w-auto">
        </a>
        <span class="pill pill-gold">Admin</span>

        <div class="ml-auto flex items-center gap-2 sm:gap-3">
            <!-- Notification bell -->
            @include('partials.notification-bell')

            <a href="{{ route('dashboard') }}" class="btn-secondary">
                <x-icon.grid class="h-4 w-4" />
                <span class="hidden sm:inline">View site</span>
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="topbar-action" aria-label="Log out"><x-icon.logout /></button>
            </form>
        </div>
    </header>

    <!-- Sidebar -->
    <aside class="fixed bottom-0 left-0 top-16 z-40 flex w-64 -translate-x-full flex-col px-3 py-4 transition-transform lg:translate-x-0"
           style="background-color: var(--zone-primary);" data-sidebar>
        <nav class="flex-1 space-y-1 overflow-y-auto">
            <div class="sidebar-heading">Admin</div>
            <a href="{{ route('admin.dashboard') }}" class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">
                <x-icon.grid /> <span>Overview</span>
            </a>
            <a href="{{ route('admin.reports.index') }}" class="sidebar-link {{ request()->routeIs('admin.reports.*') ? 'is-active' : '' }}">
                <x-icon.chart /> <span>Profit &amp; Loss</span>
            </a>
            <a href="{{ route('admin.analytics.index') }}" class="sidebar-link {{ request()->routeIs('admin.analytics.*') ? 'is-active' : '' }}">
                <x-icon.grid /> <span>Analytics</span>
            </a>

            <div class="sidebar-heading">Manage</div>
            <a href="{{ route('admin.rentals.index') }}" class="sidebar-link {{ request()->routeIs('admin.rentals.*') ? 'is-active' : '' }}">
                <x-icon.device-phone /> <span>Rentals</span>
            </a>
            <a href="{{ route('admin.users.index') }}" class="sidebar-link {{ request()->routeIs('admin.users.*') ? 'is-active' : '' }}">
                <x-icon.users /> <span>Users</span>
            </a>
            <a href="{{ route('admin.services.index') }}" class="sidebar-link {{ request()->routeIs('admin.services.*') ? 'is-active' : '' }}">
                <x-icon.device-phone /> <span>Services &amp; Pricing</span>
            </a>
            <a href="{{ route('admin.deposits.index') }}" class="sidebar-link {{ request()->routeIs('admin.deposits.*') ? 'is-active' : '' }}">
                <x-icon.money-bill /> <span>Deposits</span>
            </a>
            <a href="{{ route('admin.transactions.index') }}" class="sidebar-link {{ request()->routeIs('admin.transactions.*') ? 'is-active' : '' }}">
                <x-icon.calendar /> <span>Transactions</span>
            </a>
            <a href="{{ route('admin.settings.edit') }}" class="sidebar-link {{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}">
                <x-icon.cog /> <span>Settings</span>
            </a>
            <a href="{{ route('admin.announcement.edit') }}" class="sidebar-link {{ request()->routeIs('admin.announcement.*') ? 'is-active' : '' }}">
                <x-icon.bell /> <span>Announcement</span>
            </a>

            <div class="sidebar-heading">Account</div>
            <a href="{{ route('account.password.edit') }}" class="sidebar-link {{ request()->routeIs('account.password.*') ? 'is-active' : '' }}">
                <x-icon.lock /> <span>Change Password</span>
            </a>
        </nav>

        <div class="mt-2 flex items-center gap-3 border-t border-white/10 pt-4">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/15 text-sm font-semibold text-white">
                {{ strtoupper(substr($user->name, 0, 1)) }}
            </span>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-white">{{ $user->name }}</p>
                <p class="text-xs text-white/50">Administrator</p>
            </div>
        </div>
    </aside>

    <div class="fixed inset-0 z-30 hidden bg-slate-900/40 lg:hidden" data-sidebar-overlay></div>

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
