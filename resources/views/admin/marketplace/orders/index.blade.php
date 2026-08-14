<x-layouts.admin title="Marketplace Orders">
    <x-admin.page-header title="Marketplace orders" subtitle="Every purchase, for investigation">
        <x-slot:icon><x-icon.grid class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="card">
        <form method="GET" class="mb-4 flex flex-wrap gap-2">
            <input type="text" name="search" value="{{ $search }}" placeholder="Buyer email, product, order ref…" class="field-input sm:max-w-xs">
            <select name="status" class="field-input sm:w-40" onchange="this.form.submit()">
                <option value="">All statuses</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn-secondary">Filter</button>
        </form>

        <div class="overflow-x-auto">
            <table class="data-table w-full">
                <thead>
                    <tr><th>ID</th><th>Buyer</th><th>Product</th><th>Seller</th><th>Amount</th><th>Status</th><th>Date</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td class="text-slate-500">#{{ $order->id }}</td>
                            <td>
                                <div class="font-medium text-slate-800">{{ $order->buyer?->name ?? '—' }}</div>
                                <div class="text-xs text-slate-400">{{ $order->buyer?->email }}</div>
                            </td>
                            <td class="text-xs text-slate-600">{{ $order->product?->name ?? '—' }}</td>
                            <td class="text-xs text-slate-500">
                                {{ $order->vendor?->display_name ?? '—' }}
                                @if ($order->product?->isWholesale())
                                    <span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-500">wholesale</span>
                                @endif
                            </td>
                            <td class="font-semibold text-slate-800">₦{{ number_format((float) $order->amount_ngn, 2) }}</td>
                            <td><span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">{{ $order->status->label() }}</span></td>
                            <td class="text-xs text-slate-500">{{ $order->created_at->format('M j, Y') }}</td>
                            <td class="text-right"><a href="{{ route('admin.marketplace.orders.show', $order) }}" class="text-sm font-medium text-pine hover:underline">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-6 text-center text-sm text-slate-400">No marketplace orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $orders->links() }}</div>
    </div>
</x-layouts.admin>
