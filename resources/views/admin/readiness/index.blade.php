@php
    $tone = [
        'pass' => ['dot' => '#059669', 'chip' => 'pill-green', 'word' => 'Ready'],
        'warn' => ['dot' => '#d97706', 'chip' => 'pill-amber', 'word' => 'Check'],
        'fail' => ['dot' => '#e11d48', 'chip' => 'pill-rose', 'word' => 'Blocker'],
        'info' => ['dot' => '#64748b', 'chip' => 'pill-slate', 'word' => 'Info'],
    ];
    $banner = [
        'pass' => ['bg' => '#ecfdf5', 'ring' => '#a7f3d0', 'fg' => '#065f46', 'title' => 'Looks ready to launch', 'sub' => 'No blockers found. Run the live provider check to confirm keys and float.'],
        'warn' => ['bg' => '#fffbeb', 'ring' => '#fde68a', 'fg' => '#92400e', 'title' => 'Almost there', 'sub' => 'No hard blockers, but some items need a look before launch.'],
        'fail' => ['bg' => '#fff1f2', 'ring' => '#fecdd3', 'fg' => '#9f1239', 'title' => 'Not ready yet', 'sub' => 'One or more blockers must be fixed before going live.'],
    ][$verdict];
@endphp
<x-layouts.admin title="Launch Readiness">
    <x-admin.page-header title="Launch Readiness" subtitle="Pre-launch checks, config only, no money moves here">
        <x-slot:icon><x-icon.shield-check class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <!-- Verdict banner -->
    <div class="fade-in mb-6 flex items-start gap-3 rounded-[var(--radius-card)] px-4 py-4 ring-1 ring-inset sm:px-5"
         style="background: {{ $banner['bg'] }}; --tw-ring-color: {{ $banner['ring'] }};">
        <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-white" style="background: {{ $tone[$verdict]['dot'] }};">
            <x-icon.shield-check class="h-5 w-5" />
        </span>
        <div class="min-w-0">
            <p class="text-sm font-bold sm:text-base" style="color: {{ $banner['fg'] }};">{{ $banner['title'] }}</p>
            <p class="text-xs sm:text-sm" style="color: {{ $banner['fg'] }}; opacity: .8;">{{ $banner['sub'] }}</p>
        </div>
    </div>

    <!-- Live provider check -->
    <div class="accent-card fade-in mb-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <h2 class="text-base font-semibold text-slate-900">Live provider check</h2>
                <p class="mt-1 text-sm text-slate-500">Reads each provider's balance from the real API (read-only, never buys). Confirms the key works and the account is funded.</p>
            </div>
            <form method="POST" action="{{ route('admin.readiness.check-providers') }}" class="shrink-0">
                @csrf
                <button type="submit" class="btn-primary">
                    <x-icon.chart class="h-4 w-4" />
                    Check providers now
                </button>
            </form>
        </div>

        @if ($providerResults)
            <div class="mt-4 overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th>Provider</th><th>Status</th><th>Balance</th><th>Detail</th></tr></thead>
                    <tbody>
                        @foreach ($providerResults as $r)
                            <tr>
                                <td class="font-medium text-slate-800">{{ $r['label'] }}</td>
                                <td><span class="pill {{ $tone[$r['status']]['chip'] }}">{{ $tone[$r['status']]['word'] }}</span></td>
                                <td class="font-semibold text-slate-800">{{ $r['balance'] !== null ? '$'.number_format($r['balance'], 2) : '—' }}</td>
                                <td class="max-w-sm text-slate-500">{{ $r['detail'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-slate-400">Last checked {{ \Illuminate\Support\Carbon::parse($providerCheckedAt)->diffForHumans() }}.</p>
        @endif
    </div>

    <!-- Passive checks -->
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        @foreach ($groups as $groupName => $checks)
            <div class="accent-card fade-in">
                <h2 class="section-title mb-3">{{ $groupName }}</h2>
                <div class="divide-y divide-slate-100">
                    @foreach ($checks as $check)
                        <div class="flex items-start gap-3 py-3">
                            <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full" style="background: {{ $tone[$check['status']]['dot'] }};"></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-sm font-medium text-slate-800">{{ $check['label'] }}</p>
                                    <span class="pill {{ $tone[$check['status']]['chip'] }} shrink-0">{{ $tone[$check['status']]['word'] }}</span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $check['detail'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</x-layouts.admin>
