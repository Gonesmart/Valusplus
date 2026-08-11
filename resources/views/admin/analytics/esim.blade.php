<x-layouts.admin title="eSIM Analytics">
    <x-admin.page-header title="eSIM Analytics" subtitle="eSIM volume, profit and subscriptions · money shown in NGN">
        <x-slot:icon><x-icon.globe class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <!-- Date range filter -->
    <form method="GET" action="{{ route('admin.analytics.esim') }}" class="mb-6 flex flex-wrap items-end gap-3">
        <div>
            <label for="from" class="field-label">From</label>
            <input id="from" type="date" name="from" value="{{ $from }}" class="field-input">
        </div>
        <div>
            <label for="to" class="field-label">To</label>
            <input id="to" type="date" name="to" value="{{ $to }}" class="field-input">
        </div>
        <button type="submit" class="btn-primary">Apply</button>
        <a href="{{ route('admin.analytics.esim') }}" class="btn-secondary">Last 30 days</a>
        @error('to') <p class="field-error w-full">{{ $message }}</p> @enderror
    </form>

    <!-- KPI band (all-time) -->
    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.kpi label="Transaction Volume" :value="\App\Support\Money::ngn($kpiVolumeNgn)" chip="all-time" delay="0s" gradient="#8c7146">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Total Profit" :value="\App\Support\Money::ngn($kpiProfitNgn)" chip="net" delay="0.06s" gradient="#2a5a4e">
            <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Active Subscriptions" :value="number_format($kpiActiveSubscriptions)" chip="ready eSIMs" delay="0.12s" gradient="#122f29">
            <x-slot:icon><x-icon.globe class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Transactions" :value="number_format($kpiTransactions)" chip="all-time" delay="0.18s" gradient="#a38857">
            <x-slot:icon><x-icon.history class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <!-- Volume & profit trend -->
    <div class="accent-card fade-in mb-6">
        <div class="mb-4 flex items-center justify-between">
            <h2 class="section-title"><span class="section-title-icon"><x-icon.chart class="h-4 w-4" /></span> Volume &amp; Profit</h2>
            <span class="text-xs text-slate-400">{{ $from }} → {{ $to }}</span>
        </div>
        @if (empty($chartData['trend']['labels']))
            <p class="py-16 text-center text-sm text-slate-400">No eSIM orders in this range.</p>
        @else
            <div class="h-72"><canvas id="chart-esim-trend"></canvas></div>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Order status donut -->
        <div class="accent-card fade-in">
            <h2 class="section-title mb-4"><span class="section-title-icon"><x-icon.grid class="h-4 w-4" /></span> Order Status (all-time)</h2>
            @if (array_sum($chartData['donut']['data']) === 0)
                <p class="py-16 text-center text-sm text-slate-400">No eSIM orders yet.</p>
            @else
                <div class="h-72"><canvas id="chart-esim-donut"></canvas></div>
            @endif
        </div>

        <!-- Top plans by revenue -->
        <div class="accent-card fade-in">
            <h2 class="section-title mb-4"><span class="section-title-icon"><x-icon.money-bill class="h-4 w-4" /></span> Top Plans by Revenue</h2>
            @if (empty($chartData['topPlans']['labels']))
                <p class="py-16 text-center text-sm text-slate-400">No eSIM orders in this range yet.</p>
            @else
                <div class="h-72"><canvas id="chart-esim-plans"></canvas></div>
            @endif
        </div>
    </div>

    {{-- Chart data as inert JSON (no inline executable JS); esim-analytics.js parses it. --}}
    <script type="application/json" id="esim-analytics-data">@json($chartData)</script>
    @vite('resources/js/esim-analytics.js')
</x-layouts.admin>
