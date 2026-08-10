<x-layouts.dashboard title="Vendor Dashboard">
    <div class="mb-6 flex items-center gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
            <x-icon.grid class="h-5 w-5" />
        </span>
        <div>
            <h1 class="text-xl font-semibold text-slate-900">{{ $vendor->display_name }}</h1>
            <p class="text-sm text-slate-500">Your vendor dashboard.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
        <div class="card">
            <p class="text-xs text-slate-400">Status</p>
            <p class="mt-1 text-lg font-semibold text-emerald-600">{{ $vendor->status->label() }}</p>
        </div>
        <div class="card">
            <p class="text-xs text-slate-400">Current tier</p>
            <p class="mt-1 text-lg font-semibold text-slate-900">{{ $vendor->tier->label() }}</p>
            <p class="text-xs text-slate-400">You keep {{ rtrim(rtrim(number_format($vendor->tier->vendorPercent(), 2), '0'), '.') }}% of each sale</p>
        </div>
        <div class="card">
            <p class="text-xs text-slate-400">Qualifying sales</p>
            <p class="mt-1 text-lg font-semibold text-slate-900">₦{{ number_format((float) $vendor->qualifying_sales_ngn, 2) }}</p>
        </div>
    </div>

    <div class="card mt-6">
        <p class="text-sm font-semibold text-slate-900">Selling tools are on the way</p>
        <p class="mt-1 text-sm text-slate-500">Product listings, account inventory, orders, earnings and payouts are being rolled out. You will see them here as they go live.</p>
        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach (['Products', 'Orders', 'Earnings', 'Payouts'] as $soon)
                <div class="rounded-[var(--radius-control)] border border-dashed border-slate-200 px-3 py-4 text-center">
                    <p class="text-sm font-medium text-slate-500">{{ $soon }}</p>
                    <p class="text-[11px] text-slate-400">Coming soon</p>
                </div>
            @endforeach
        </div>
    </div>
</x-layouts.dashboard>
