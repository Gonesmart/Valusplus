<x-layouts.admin title="Marketplace Analytics">
    <x-admin.page-header title="Marketplace Analytics" subtitle="Sales, site commission and top performers · all money in NGN">
        <x-slot:icon><x-icon.grid class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <!-- Date range filter -->
    <form method="GET" action="{{ route('admin.analytics.marketplace') }}" class="mb-6 flex flex-wrap items-end gap-3">
        <div>
            <label for="from" class="field-label">From</label>
            <input id="from" type="date" name="from" value="{{ $from }}" class="field-input">
        </div>
        <div>
            <label for="to" class="field-label">To</label>
            <input id="to" type="date" name="to" value="{{ $to }}" class="field-input">
        </div>
        <button type="submit" class="btn-primary">Apply</button>
        <a href="{{ route('admin.analytics.marketplace') }}" class="btn-secondary">Last 30 days</a>
        @error('to') <p class="field-error w-full">{{ $message }}</p> @enderror
    </form>

    <!-- KPI band (all-time) -->
    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.kpi label="Total Sales" :value="\App\Support\Money::ngn($kpiSalesNgn)" chip="all-time" delay="0s" gradient="#122f29">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Site Commission" :value="\App\Support\Money::ngn($kpiCommissionNgn)" chip="site profit" delay="0.06s" gradient="#2a5a4e">
            <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Top Product" :value="$topProduct['name'] ?? '—'"
            :sub="$topProduct ? \App\Support\Money::ngn($topProduct['revenue']) : 'No sales yet'" chip="best seller" delay="0.12s" gradient="#8c7146">
            <x-slot:icon><x-icon.device-phone class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Top Category" :value="$topCategory['name'] ?? '—'"
            :sub="$topCategory ? \App\Support\Money::ngn($topCategory['revenue']) : 'No sales yet'" chip="best category" delay="0.18s" gradient="#a38857">
            <x-slot:icon><x-icon.grid class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <!-- Sales & commission trend -->
    <div class="accent-card fade-in mb-6">
        <div class="mb-4 flex items-center justify-between">
            <h2 class="section-title"><span class="section-title-icon"><x-icon.chart class="h-4 w-4" /></span> Sales &amp; Site Commission</h2>
            <span class="text-xs text-slate-400">{{ $from }} → {{ $to }}</span>
        </div>
        @if (empty($chartData['trend']['labels']))
            <p class="py-16 text-center text-sm text-slate-400">No marketplace sales in this range.</p>
        @else
            <div class="h-72"><canvas id="chart-mkt-trend"></canvas></div>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Gross revenue by product -->
        <div class="accent-card fade-in">
            <h2 class="section-title mb-4"><span class="section-title-icon"><x-icon.money-bill class="h-4 w-4" /></span> Gross Revenue by Product</h2>
            @if (empty($chartData['byProduct']['labels']))
                <p class="py-16 text-center text-sm text-slate-400">No sales yet.</p>
            @else
                <div class="h-72"><canvas id="chart-mkt-product"></canvas></div>
            @endif
        </div>

        <!-- Gross revenue by category -->
        <div class="accent-card fade-in">
            <h2 class="section-title mb-4"><span class="section-title-icon"><x-icon.grid class="h-4 w-4" /></span> Gross Revenue by Category</h2>
            @if (empty($chartData['byCategory']['labels']))
                <p class="py-16 text-center text-sm text-slate-400">No sales yet.</p>
            @else
                <div class="h-72"><canvas id="chart-mkt-category"></canvas></div>
            @endif
        </div>
    </div>

    <!-- Top vendors (with tier + site commission generated) -->
    <div class="accent-card fade-in mt-6">
        <h2 class="section-title mb-4"><span class="section-title-icon"><x-icon.users class="h-4 w-4" /></span> Top Vendors</h2>
        @if ($topVendors->isEmpty())
            <p class="py-12 text-center text-sm text-slate-400">No vendor sales yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th>Vendor</th><th>Tier</th><th>Gross revenue</th><th>Site commission</th></tr></thead>
                    <tbody>
                        @foreach ($topVendors as $v)
                            <tr>
                                <td class="font-medium text-slate-800">{{ $v['name'] }}</td>
                                <td><span class="pill pill-amber">{{ $v['tier'] }}</span></td>
                                <td class="font-semibold text-slate-800">{{ \App\Support\Money::ngn($v['revenue']) }}</td>
                                <td class="font-semibold text-emerald-600">{{ \App\Support\Money::ngn($v['commission']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Chart data as inert JSON (no inline executable JS); marketplace-analytics.js parses it. --}}
    <script type="application/json" id="marketplace-analytics-data">@json($chartData)</script>
    @vite('resources/js/marketplace-analytics.js')
</x-layouts.admin>
