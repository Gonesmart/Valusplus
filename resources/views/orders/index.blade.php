<x-layouts.dashboard title="Purchase History">
    <x-list-card
        title="Purchase History"
        subtitle="Every number you've rented and its verification code."
        search-placeholder="Search by number or service..."
        :statuses="collect($statuses)->mapWithKeys(fn($s) => [$s->value => ucfirst($s->value)])->all()">
        <x-slot:icon><x-icon.history class="h-5 w-5" style="color: var(--zone-primary);" /></x-slot:icon>

        @if ($orders->isEmpty())
            <x-empty-state title="No purchases found">
                <x-slot:icon><x-icon.history class="h-6 w-6" /></x-slot:icon>
            </x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Service</th>
                            <th>Number</th>
                            <th>Code</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td class="table-ref-id">{{ $order->id }}</td>
                                <td class="font-medium text-slate-800">{{ $order->service->name }} · {{ $order->country->name }}</td>
                                <td class="font-mono text-xs">{{ $order->phone_number }}</td>
                                <td>
                                    @if ($order->code)
                                        <span class="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700">{{ $order->code }}</span>
                                    @else
                                        <span class="text-slate-300">, </span>
                                    @endif
                                </td>
                                <td class="text-slate-600">{{ \App\Support\Money::ngnFromUsd((float) $order->user_price) }}</td>
                                <td><x-order-status-badge :status="$order->status" /></td>
                                <td class="text-slate-500">{{ $order->created_at->format('M j, Y g:ia') }}</td>
                                <td class="text-right">
                                    <a href="{{ route('orders.show', $order) }}" class="btn-secondary">View</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-6 py-4">
                {{ $orders->links() }}
            </div>
        @endif
    </x-list-card>
</x-layouts.dashboard>
