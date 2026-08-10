<x-layouts.dashboard title="Sales">
    <div class="mb-6 flex items-center gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
            <x-icon.money-bill class="h-5 w-5" />
        </span>
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Sales</h1>
            <p class="text-sm text-slate-500">Your marketplace orders and earnings.</p>
        </div>
    </div>

    <div class="card mb-6">
        <p class="text-xs text-slate-400">Held (in buyer-protection window)</p>
        <p class="mt-1 text-2xl font-bold text-slate-900">₦{{ number_format($totalHeldNgn, 2) }}</p>
        <p class="text-xs text-slate-400">Released to your available balance after buyer protection clears.</p>
    </div>

    @if ($orders->isEmpty())
        <x-empty-state title="No sales yet">
            <x-slot:icon><x-icon.money-bill class="h-6 w-6" /></x-slot:icon>
            Your orders will appear here once customers start buying.
        </x-empty-state>
    @else
        <div class="card">
            <div class="overflow-x-auto">
                <table class="data-table w-full">
                    <thead>
                        <tr><th>Order</th><th>Product</th><th>Sale</th><th>Fee</th><th>You earn</th><th>Status</th><th>Date</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td class="text-slate-400">#{{ $order->id }}</td>
                                <td class="text-sm text-slate-700">{{ $order->product?->name }}</td>
                                <td class="text-sm text-slate-600">₦{{ number_format((float) $order->amount_ngn, 2) }}</td>
                                <td class="text-xs text-slate-400">₦{{ number_format((float) $order->commission_ngn, 2) }}</td>
                                <td class="text-sm font-medium text-emerald-600">₦{{ number_format((float) $order->vendor_net_ngn, 2) }}</td>
                                <td><span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">{{ $order->status->label() }}</span></td>
                                <td class="text-xs text-slate-400">{{ $order->created_at->format('M j, Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $orders->links() }}</div>
        </div>
    @endif
</x-layouts.dashboard>
