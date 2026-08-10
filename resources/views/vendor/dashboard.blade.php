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

            @if ($vendor->nextTier())
                <div class="mt-3">
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-gold" style="width: {{ $vendor->tierProgressPercent() }}%"></div>
                    </div>
                    <p class="mt-1.5 text-[11px] text-slate-400">
                        ₦{{ number_format($vendor->amountToNextTierNgn(), 0) }} more in cleared sales to reach
                        {{ $vendor->nextTier()->label() }} ({{ rtrim(rtrim(number_format($vendor->nextTier()->vendorPercent(), 2), '0'), '.') }}%)
                    </p>
                </div>
            @else
                <p class="mt-3 text-[11px] font-medium text-emerald-600">Top tier reached, best rate unlocked.</p>
            @endif
        </div>
        <div class="card">
            <p class="text-xs text-slate-400">Available to withdraw</p>
            <p class="mt-1 text-lg font-semibold text-emerald-600">₦{{ number_format($vendor->availableEarningsNgn(), 2) }}</p>
            <p class="text-xs text-slate-400">₦{{ number_format($vendor->pendingEarningsNgn(), 2) }} still in buyer protection</p>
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
        <a href="{{ route('vendor.payouts.index') }}" class="card text-center transition hover:-translate-y-0.5 hover:shadow-lg">
            <x-icon.wallet class="mx-auto h-6 w-6 text-pine" />
            <p class="mt-2 text-sm font-semibold text-slate-800">Payouts</p>
            <p class="text-[11px] text-slate-400">Withdraw earnings</p>
        </a>
        <a href="{{ route('vendor.disputes.index') }}" class="card text-center transition hover:-translate-y-0.5 hover:shadow-lg">
            <x-icon.shield-check class="mx-auto h-6 w-6 text-pine" />
            <p class="mt-2 text-sm font-semibold text-slate-800">Disputes</p>
            <p class="text-[11px] text-slate-400">Buyer issues</p>
        </a>
    </div>
</x-layouts.dashboard>
