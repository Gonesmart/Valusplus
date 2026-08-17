<x-layouts.admin title="Analytics">
    <x-admin.page-header title="Analytics" subtitle="Deposits, profit, rentals and new users · pick a window below">
        <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    @php
        $ranges = ['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days'];
        $activeRange = in_array($range, ['today', '7d', '30d'], true) ? $range : '30d';
    @endphp

    <!-- Quick range toggle -->
    <div class="mb-6 flex flex-wrap items-center gap-2">
        @foreach ($ranges as $key => $label)
            <a href="{{ route('admin.analytics.index', ['range' => $key]) }}"
               @class([
                   'rounded-full px-4 py-2 text-sm font-semibold transition',
                   'text-white shadow-sm' => $activeRange === $key,
                   'bg-slate-100 text-slate-600 hover:bg-slate-200' => $activeRange !== $key,
               ])
               @style(['background-color: var(--zone-primary)' => $activeRange === $key])>
                {{ $label }}
            </a>
        @endforeach
        <span class="ml-1 text-xs text-slate-400">{{ $from }} &rarr; {{ $to }}</span>
    </div>

    <!-- Windowed KPI band: the actual money in, profit kept, rentals and users for the selected window -->
    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.kpi label="Deposits" :value="\App\Support\Money::ngn($kpiDepositsNgn)" chip="money in" delay="0s"
            gradient="#122f29">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Profit" :value="\App\Support\Money::ngn($kpiProfitNgn)" chip="kept" delay="0.06s"
            gradient="#2a5a4e">
            <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Completed Rentals" :value="number_format($kpiCompletedRentals)" chip="in range" delay="0.12s"
            gradient="#8c7146">
            <x-slot:icon><x-icon.device-phone class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="New Users" :value="number_format($kpiNewUsers)" :sub="number_format($kpiTotalUsers).' total'" chip="in range" delay="0.18s"
            gradient="#a38857">
            <x-slot:icon><x-icon.users class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <!-- Revenue & profit trend -->
    <div class="accent-card fade-in mb-6">
        <div class="mb-4 flex items-center justify-between">
            <h2 class="section-title"><span class="section-title-icon"><x-icon.chart class="h-4 w-4" /></span> Revenue &amp; Profit</h2>
            <span class="text-xs text-slate-400">{{ $from }} → {{ $to }}</span>
        </div>
        <div class="h-72"><canvas id="chart-trend"></canvas></div>
    </div>

    <!-- User growth -->
    <div class="accent-card fade-in mb-6">
        <div class="mb-4 flex items-center justify-between">
            <h2 class="section-title"><span class="section-title-icon"><x-icon.users class="h-4 w-4" /></span> User Growth</h2>
            <span class="text-xs text-slate-400">{{ $from }} → {{ $to }}</span>
        </div>
        @if (empty($chartData['userGrowth']['labels']))
            <p class="py-16 text-center text-sm text-slate-400">No new users in this range.</p>
        @else
            <div class="h-64"><canvas id="chart-user-growth"></canvas></div>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Rental status donut -->
        <div class="accent-card fade-in">
            <h2 class="section-title mb-4"><span class="section-title-icon"><x-icon.grid class="h-4 w-4" /></span> Rental Status (all-time)</h2>
            <div class="h-72"><canvas id="chart-donut"></canvas></div>
        </div>

        <!-- Top services by revenue -->
        <div class="accent-card fade-in">
            <h2 class="section-title mb-4"><span class="section-title-icon"><x-icon.money-bill class="h-4 w-4" /></span> Top Services by Revenue</h2>
            @if (empty($chartData['topServices']['labels']))
                <p class="py-16 text-center text-sm text-slate-400">No orders in this range yet.</p>
            @else
                <div class="h-72"><canvas id="chart-top-services"></canvas></div>
            @endif
        </div>
    </div>

    <!-- Top users by spend -->
    <div class="accent-card fade-in mt-6">
        <h2 class="section-title mb-4"><span class="section-title-icon"><x-icon.users class="h-4 w-4" /></span> Top Users by Spend</h2>
        @if (empty($chartData['topUsers']['labels']))
            <p class="py-16 text-center text-sm text-slate-400">No spend recorded yet.</p>
        @else
            <div class="h-72"><canvas id="chart-top-users"></canvas></div>
        @endif
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Recent transactions (same source as Overview) -->
        <div class="accent-card fade-in">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="section-title"><span class="section-title-icon"><x-icon.calendar class="h-4 w-4" /></span> Recent Transactions</h2>
                <a href="{{ route('admin.transactions.index') }}" class="text-xs font-semibold" style="color: var(--zone-accent);">View all</a>
            </div>
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th>User</th><th>Type</th><th>Amount</th><th>When</th></tr></thead>
                    <tbody>
                        @forelse ($recentTransactions as $t)
                            <tr>
                                <td class="max-w-[11rem] truncate text-slate-600">{{ $t->user->email }}</td>
                                <td class="text-slate-700">{{ ucfirst($t->type->value) }}</td>
                                <td class="font-semibold text-slate-800">{{ \App\Support\Money::ngn($toNgn((float) $t->amount)) }}</td>
                                <td class="text-slate-500">{{ $t->created_at->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-6 py-6 text-center text-slate-400">No transactions yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent rentals (same source as Overview) -->
        <div class="accent-card fade-in">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="section-title"><span class="section-title-icon"><x-icon.history class="h-4 w-4" /></span> Recent Rentals</h2>
                <a href="{{ route('admin.rentals.index') }}" class="text-xs font-semibold" style="color: var(--zone-accent);">View all</a>
            </div>
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th>Service</th><th>User</th><th>Status</th><th>Price</th></tr></thead>
                    <tbody>
                        @forelse ($recentRentals as $o)
                            <tr>
                                <td class="font-medium text-slate-800">{{ $o->service->name }}</td>
                                <td class="max-w-[9rem] truncate text-slate-500">{{ $o->user->email }}</td>
                                <td><x-order-status-badge :status="$o->status" /></td>
                                <td class="font-semibold text-slate-800">{{ \App\Support\Money::ngn($toNgn((float) $o->user_price)) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-6 py-6 text-center text-slate-400">No rentals yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Chart data as inert JSON (no inline executable JS); analytics.js parses it. --}}
    <script type="application/json" id="analytics-data">@json($chartData)</script>
    @vite('resources/js/analytics.js')
</x-layouts.admin>
