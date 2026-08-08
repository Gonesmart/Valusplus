@forelse ($recentOrders as $order)
    <a href="{{ route('orders.show', $order) }}" class="flex items-center justify-between gap-4 rounded-[var(--radius-control)] px-3 py-3 transition hover:bg-slate-50">
        <div class="min-w-0">
            <div class="truncate text-sm font-medium text-slate-900">{{ $order->service->name }} · {{ $order->country->name }}</div>
            <div class="truncate text-xs text-slate-400">{{ $order->phone_number }} &middot; {{ $order->created_at->diffForHumans() }}</div>
        </div>
        <x-order-status-badge :status="$order->status" />
    </a>
@empty
    <p class="px-3 py-6 text-center text-sm text-slate-400">No orders yet — buy your first number above.</p>
@endforelse
