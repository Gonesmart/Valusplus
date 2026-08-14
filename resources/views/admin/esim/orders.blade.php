<x-layouts.admin title="eSIM Orders">
    <x-admin.page-header title="eSIM Orders" subtitle="Every customer eSIM purchase and its outcome">
        <x-slot:icon><x-icon.history class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-3">
        <x-admin.kpi label="Total Orders" :value="number_format($kpiOrders)" chip="all time" gradient="#122f29">
            <x-slot:icon><x-icon.history class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Completed" :value="number_format($kpiCompleted)" chip="delivered" delay="0.06s" gradient="#2a5a4e">
            <x-slot:icon><x-icon.check class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Gross Profit" :value="'$'.number_format($kpiProfit, 2)" chip="on completed" delay="0.12s" gradient="#8c7146">
            <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <div class="card">
        <form method="GET" class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="min-w-0 flex-1">
                <label class="field-label">Search</label>
                <input type="text" name="search" value="{{ $search }}" placeholder="Customer email, ICCID, or ref..." class="field-input">
            </div>
            <div>
                <label class="field-label">Status</label>
                <select name="status" class="field-input">
                    <option value="">All</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s->value }}" @selected($status === $s->value)>{{ ucfirst($s->value) }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-secondary shrink-0">Filter</button>
        </form>

        <div class="overflow-x-auto">
            <table class="data-table w-full">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Customer</th>
                        <th>Plan</th>
                        <th>Provider</th>
                        <th>ICCID</th>
                        <th>Paid</th>
                        <th>Profit</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $order)
                        <tr>
                            <td class="text-slate-500">#{{ $order->id }}{{ $order->is_topup ? ' (top-up)' : '' }}</td>
                            <td>
                                <div class="font-medium text-slate-800">{{ $order->user?->name ?? '—' }}</div>
                                <div class="text-xs text-slate-400">{{ $order->user?->email }}</div>
                            </td>
                            <td class="text-xs text-slate-600">{{ $order->plan?->name ?? '—' }}</td>
                            <td class="text-xs text-slate-500">{{ $adminName($order->provider) }}</td>
                            <td class="font-mono text-[11px] text-slate-500">{{ $order->profile?->iccid ?? '—' }}</td>
                            <td class="text-xs text-slate-600">${{ number_format((float) $order->amount_paid, 2) }}</td>
                            <td @class(['text-xs font-medium', 'text-emerald-600' => (float) $order->profit >= 0, 'text-rose-600' => (float) $order->profit < 0])>
                                ${{ number_format((float) $order->profit, 2) }}
                            </td>
                            <td><span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">{{ ucfirst($order->status->value) }}</span></td>
                            <td class="text-xs text-slate-500">{{ $order->created_at->format('M j, Y') }}</td>
                            <td class="text-right"><a href="{{ route('admin.esim.orders.show', $order) }}" class="text-sm font-medium text-pine hover:underline">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="py-6 text-center text-sm text-slate-400">No eSIM orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $orders->links() }}</div>
    </div>
</x-layouts.admin>
