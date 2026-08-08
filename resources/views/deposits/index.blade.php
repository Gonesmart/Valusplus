<x-layouts.dashboard title="Deposit History">
    <x-list-card
        title="Deposit History"
        subtitle="Wallet funding via bank transfer."
        search-placeholder="Search deposits..."
        :statuses="['pending' => 'Pending', 'completed' => 'Completed', 'failed' => 'Failed', 'partially_paid' => 'Partially Paid', 'expired' => 'Expired', 'refunded' => 'Refunded']">
        <x-slot:icon><x-icon.money-bill class="h-5 w-5" style="color: var(--zone-primary);" /></x-slot:icon>

        @if ($deposits->isEmpty())
            <x-empty-state title="No deposit records found">
                <x-slot:icon><x-icon.money-bill class="h-6 w-6" /></x-slot:icon>
            </x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Reference</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($deposits as $deposit)
                            <tr>
                                <td class="table-ref-id">{{ $deposit->id }}</td>
                                <td class="font-mono text-xs">{{ $deposit->gateway_reference }}</td>
                                <td class="font-semibold text-slate-800">{{ \App\Support\Money::depositAmount($deposit->amount_ngn, $deposit->amount_usd) }}</td>
                                <td class="text-slate-600">{{ ucwords(str_replace('_', ' ', $deposit->method->value)) }}</td>
                                <td><x-deposit-status-badge :status="$deposit->status" /></td>
                                <td class="text-slate-500">{{ $deposit->created_at->format('M j, Y g:ia') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-6 py-4">
                {{ $deposits->links() }}
            </div>
        @endif
    </x-list-card>
</x-layouts.dashboard>
