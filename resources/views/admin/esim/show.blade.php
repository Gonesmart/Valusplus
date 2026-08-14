<x-layouts.admin title="eSIM order #{{ $order->id }}">
    <a href="{{ route('admin.esim.orders.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-pine">
        <x-icon.chevron-down class="h-4 w-4 rotate-90" /> Back to eSIM orders
    </a>

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-bold text-slate-900">eSIM order #{{ $order->id }}{{ $order->is_topup ? ' · top-up' : '' }}</h1>
            <p class="text-sm text-slate-500">{{ $order->created_at->format('M j, Y g:ia') }}</p>
        </div>
        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">{{ ucfirst($order->status->value) }}</span>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="card">
            <h2 class="text-base font-semibold text-slate-900">Order &amp; provider</h2>
            <dl class="mt-4 divide-y divide-slate-100 text-sm">
                <x-admin.detail-row label="Provider (real)">{{ $adminName($order->provider) }}</x-admin.detail-row>
                <x-admin.detail-row label="Plan">{{ $order->plan?->name ?? '—' }}</x-admin.detail-row>
                <x-admin.detail-row label="Provider order ref"><span class="font-mono text-xs">{{ $order->provider_order_ref ?: '—' }}</span></x-admin.detail-row>
                <x-admin.detail-row label="Transaction ID"><span class="font-mono text-xs">{{ $order->transaction_id ?: '—' }}</span></x-admin.detail-row>
                @if ($order->failure_reason)
                    <x-admin.detail-row label="Failure reason"><span class="text-rose-600">{{ $order->failure_reason }}</span></x-admin.detail-row>
                @endif
            </dl>
        </div>

        <div class="card">
            <h2 class="text-base font-semibold text-slate-900">Customer</h2>
            <dl class="mt-4 divide-y divide-slate-100 text-sm">
                <x-admin.detail-row label="Name">{{ $order->user?->name ?? '—' }}</x-admin.detail-row>
                <x-admin.detail-row label="Email"><span class="break-all">{{ $order->user?->email ?? '—' }}</span></x-admin.detail-row>
            </dl>
        </div>

        <div class="card lg:col-span-2">
            <h2 class="text-base font-semibold text-slate-900">eSIM installation</h2>
            @if ($order->profile)
                <dl class="mt-4 grid grid-cols-1 gap-x-8 divide-y divide-slate-100 text-sm sm:grid-cols-2 sm:divide-y-0">
                    <x-admin.detail-row label="ICCID"><span class="font-mono text-xs">{{ $order->profile->iccid ?: '—' }}</span></x-admin.detail-row>
                    <x-admin.detail-row label="IMSI"><span class="font-mono text-xs">{{ $order->profile->imsi ?: '—' }}</span></x-admin.detail-row>
                    <x-admin.detail-row label="Activation code"><span class="break-all font-mono text-xs">{{ $order->profile->activation_code ?: '—' }}</span></x-admin.detail-row>
                    <x-admin.detail-row label="SM-DP+ address"><span class="break-all font-mono text-xs">{{ $order->profile->smdp_address ?: '—' }}</span></x-admin.detail-row>
                    <x-admin.detail-row label="Profile status">{{ $order->profile->status ?: '—' }}</x-admin.detail-row>
                    <x-admin.detail-row label="Expires">{{ $order->profile->expires_at ? $order->profile->expires_at->format('M j, Y') : '—' }}</x-admin.detail-row>
                </dl>
            @else
                <p class="mt-3 text-sm text-slate-400">No eSIM profile provisioned (order not completed).</p>
            @endif
        </div>

        <div class="card lg:col-span-2">
            <h2 class="text-base font-semibold text-slate-900">Money &amp; refund</h2>
            <dl class="mt-4 grid grid-cols-1 gap-x-8 divide-y divide-slate-100 text-sm sm:grid-cols-2 sm:divide-y-0">
                <x-admin.detail-row label="Paid (USD)">${{ number_format((float) $order->amount_paid, 2) }}</x-admin.detail-row>
                <x-admin.detail-row label="Our cost (USD)">${{ number_format((float) $order->provider_cost, 2) }}</x-admin.detail-row>
                <x-admin.detail-row label="Profit (USD)">${{ number_format((float) $order->profit, 2) }}</x-admin.detail-row>
                <x-admin.detail-row label="Refund processed">{{ $order->refund_processed ? 'Yes' : 'No' }}</x-admin.detail-row>
                <x-admin.detail-row label="Provider refunded us">{{ $order->provider_refunded ? 'Yes' : 'No' }}</x-admin.detail-row>
                <x-admin.detail-row label="Completed at">{{ $order->completed_at ? $order->completed_at->format('M j, Y g:ia') : '—' }}</x-admin.detail-row>
            </dl>
        </div>
    </div>
</x-layouts.admin>
