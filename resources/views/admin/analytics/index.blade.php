<x-layouts.admin title="Analytics">
    <x-admin.page-header title="Analytics" subtitle="Revenue & profit trends · same figures as Overview and P&L, sliced by date">
        <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <!-- Date range filter -->
    <form method="GET" action="{{ route('admin.analytics.index') }}" class="mb-6 flex flex-wrap items-end gap-3">
        <div>
            <label for="from" class="field-label">From</label>
            <input id="from" type="date" name="from" value="{{ $from }}" class="field-input">
        </div>
        <div>
            <label for="to" class="field-label">To</label>
            <input id="to" type="date" name="to" value="{{ $to }}" class="field-input">
        </div>
        <button type="submit" class="btn-primary">Apply</button>
        <a href="{{ route('admin.analytics.index') }}" class="btn-secondary">Last 30 days</a>
        @error('to') <p class="field-error w-full">{{ $message }}</p> @enderror
    </form>

    <!-- Range KPI band (NGN; underlying revenue/profit are the same user_price/profit columns) -->
    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.kpi label="Revenue (selected range)" :value="\App\Support\Money::ngn($rangeRevenueNgn)" chip="range" delay="0s"
            gradient="linear-gradient(135deg,#5C1A2E 0%,#431322 100%)">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Profit (selected range)" :value="\App\Support\Money::ngn($rangeProfitNgn)" chip="range" delay="0.06s"
            gradient="linear-gradient(135deg,#059669 0%,#047857 100%)">
            <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Completed Rentals" :value="number_format($statusBuckets['completed'])"
            :sub="number_format($statusBuckets['failed']).' failed · '.number_format($statusBuckets['pending']).' pending'" chip="all-time" delay="0.12s"
            gradient="linear-gradient(135deg,#0d1b71 0%,#1e2a8a 100%)">
            <x-slot:icon><x-icon.device-phone class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Total Users" :value="number_format($kpiTotalUsers)" chip="all-time" delay="0.18s"
            gradient="linear-gradient(135deg,#d97706 0%,#b45309 100%)">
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
