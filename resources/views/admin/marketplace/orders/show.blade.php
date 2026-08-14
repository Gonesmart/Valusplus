<x-layouts.admin title="Order #{{ $order->id }}">
    <a href="{{ route('admin.marketplace.orders.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-pine">
        <x-icon.chevron-down class="h-4 w-4 rotate-90" /> Back to orders
    </a>

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Marketplace order #{{ $order->id }}</h1>
            <p class="text-sm text-slate-500">{{ $order->created_at->format('M j, Y g:ia') }}</p>
        </div>
        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">{{ $order->status->label() }}</span>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="card">
            <h2 class="text-base font-semibold text-slate-900">Order &amp; source</h2>
            <dl class="mt-4 divide-y divide-slate-100 text-sm">
                <x-admin.detail-row label="Product">{{ $order->product?->name ?? '—' }}</x-admin.detail-row>
                <x-admin.detail-row label="Source (real)">{{ $source }}</x-admin.detail-row>
                @if ($order->product?->isWholesale())
                    <x-admin.detail-row label="Supplier order ID"><span class="font-mono text-xs">{{ $order->external_order_id ?: '—' }}</span></x-admin.detail-row>
                    <x-admin.detail-row label="Delivery confirmed">{{ $order->provider_uncertain ? 'UNCERTAIN — reconcile' : 'Yes' }}</x-admin.detail-row>
                @endif
                <x-admin.detail-row label="Delivered at">{{ $order->delivered_at ? $order->delivered_at->format('M j, Y g:ia') : '—' }}</x-admin.detail-row>
            </dl>
        </div>

        <div class="card">
            <h2 class="text-base font-semibold text-slate-900">Buyer &amp; money</h2>
            <dl class="mt-4 divide-y divide-slate-100 text-sm">
                <x-admin.detail-row label="Buyer">{{ $order->buyer?->name ?? '—' }}</x-admin.detail-row>
                <x-admin.detail-row label="Email"><span class="break-all">{{ $order->buyer?->email ?? '—' }}</span></x-admin.detail-row>
                <x-admin.detail-row label="Amount">₦{{ number_format((float) $order->amount_ngn, 2) }}</x-admin.detail-row>
                <x-admin.detail-row label="Wallet debit (USD)">${{ number_format((float) $order->amount_usd, 2) }}</x-admin.detail-row>
                <x-admin.detail-row label="Refunded">{{ $order->refund_processed ? 'Yes' : 'No' }}</x-admin.detail-row>
            </dl>
        </div>

        <div class="card lg:col-span-2">
            <h2 class="text-base font-semibold text-slate-900">Delivered account</h2>
            <p class="mt-1 text-xs text-slate-400">Shown for investigation only. This view is recorded in the audit log.</p>
            @if ($credentials !== [])
                <dl class="mt-4 divide-y divide-slate-100 text-sm">
                    @foreach ($credentials as $label => $value)
                        <x-admin.detail-row :label="$label"><span class="break-all font-mono text-xs">{{ $value }}</span></x-admin.detail-row>
                    @endforeach
                </dl>
            @else
                <p class="mt-3 text-sm text-slate-400">No account delivered on this order (not completed, or refunded).</p>
            @endif
        </div>
    </div>
</x-layouts.admin>
