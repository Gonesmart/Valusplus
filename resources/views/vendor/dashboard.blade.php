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

    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <a href="{{ route('vendor.products.index') }}" class="card text-center transition hover:-translate-y-0.5 hover:shadow-lg">
            <x-icon.device-phone class="mx-auto h-6 w-6 text-pine" />
            <p class="mt-2 text-sm font-semibold text-slate-800">Products</p>
            <p class="text-[11px] text-slate-400">Manage listings</p>
        </a>
        <a href="{{ route('vendor.sales') }}" class="card text-center transition hover:-translate-y-0.5 hover:shadow-lg">
            <x-icon.money-bill class="mx-auto h-6 w-6 text-pine" />
            <p class="mt-2 text-sm font-semibold text-slate-800">Sales</p>
            <p class="text-[11px] text-slate-400">Orders &amp; earnings</p>
        </a>
        @foreach (['Payouts', 'Disputes'] as $soon)
            <div class="rounded-[var(--radius-control)] border border-dashed border-slate-200 px-3 py-6 text-center">
                <p class="text-sm font-medium text-slate-500">{{ $soon }}</p>
                <p class="text-[11px] text-slate-400">Coming soon</p>
            </div>
        @endforeach
    </div>
</x-layouts.dashboard>
