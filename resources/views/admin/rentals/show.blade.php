<x-layouts.admin title="Rental #{{ $order->id }}">
    <a href="{{ route('admin.rentals.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-pine">
        <x-icon.chevron-down class="h-4 w-4 rotate-90" /> Back to rentals
    </a>

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Rental #{{ $order->id }}</h1>
            <p class="text-sm text-slate-500">SMS verification order · {{ $order->created_at->format('M j, Y g:ia') }}</p>
        </div>
        <div class="flex items-center gap-2">
            <x-order-status-badge :status="$order->status" />
            @if ($order->status === \App\Enums\OrderStatus::Pending)
                <form method="POST" action="{{ route('admin.rentals.cancel', $order) }}">@csrf
                    <button type="submit" class="btn-secondary">Cancel &amp; refund</button>
                </form>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="card">
            <h2 class="text-base font-semibold text-slate-900">Order &amp; provider</h2>
            <dl class="mt-4 divide-y divide-slate-100 text-sm">
                <x-admin.detail-row label="Provider (real)">{{ \App\Enums\Provider::adminName($order->provider) }}</x-admin.detail-row>
                <x-admin.detail-row label="Provider order ID"><span class="font-mono text-xs">{{ $order->provider_order_id ?: '—' }}</span></x-admin.detail-row>
                <x-admin.detail-row label="Phone number"><span class="font-mono">{{ $order->phone_number ?: '—' }}</span></x-admin.detail-row>
                <x-admin.detail-row label="Code received">
                    <span class="font-mono font-semibold text-slate-900">{{ $order->full_code ?: $order->code ?: '—' }}</span>
                </x-admin.detail-row>
                <x-admin.detail-row label="Expires">{{ $order->expires_at ? $order->expires_at->format('M j, Y g:ia') : '—' }}</x-admin.detail-row>
            </dl>
        </div>

        <div class="card">
            <h2 class="text-base font-semibold text-slate-900">Customer &amp; service</h2>
            <dl class="mt-4 divide-y divide-slate-100 text-sm">
                <x-admin.detail-row label="Customer">{{ $order->user?->name ?? '—' }}</x-admin.detail-row>
                <x-admin.detail-row label="Email"><span class="break-all">{{ $order->user?->email ?? '—' }}</span></x-admin.detail-row>
                <x-admin.detail-row label="Service">{{ $order->service?->name ?? '—' }}</x-admin.detail-row>
                <x-admin.detail-row label="Country">{{ $order->country?->name ?? '—' }}</x-admin.detail-row>
            </dl>
        </div>

        <div class="card lg:col-span-2">
            <h2 class="text-base font-semibold text-slate-900">Money &amp; refund</h2>
            <dl class="mt-4 grid grid-cols-1 gap-x-8 divide-y divide-slate-100 text-sm sm:grid-cols-2 sm:divide-y-0">
                <x-admin.detail-row label="Charged to customer">{{ \App\Support\Money::ngn($toNgn((float) $order->user_price)) }}</x-admin.detail-row>
                <x-admin.detail-row label="Our cost">{{ \App\Support\Money::ngn($toNgn((float) $order->cost)) }}</x-admin.detail-row>
                <x-admin.detail-row label="Profit">{{ \App\Support\Money::ngn($toNgn((float) $order->profit)) }}</x-admin.detail-row>
                <x-admin.detail-row label="Refund pending">{{ $order->refund_pending ? 'Yes' : 'No' }}</x-admin.detail-row>
                <x-admin.detail-row label="Refund processed">{{ $order->refund_processed ? 'Yes' : 'No' }}</x-admin.detail-row>
                <x-admin.detail-row label="Provider refunded us">{{ $order->provider_refunded ? 'Yes' : 'No' }}</x-admin.detail-row>
                <x-admin.detail-row label="Provider cancelled">{{ $order->provider_cancelled ? 'Yes' : 'No' }}</x-admin.detail-row>
                <x-admin.detail-row label="Cancelled at">{{ $order->cancelled_at ? $order->cancelled_at->format('M j, Y g:ia') : '—' }}</x-admin.detail-row>
            </dl>
        </div>
    </div>
</x-layouts.admin>
