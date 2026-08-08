<x-layouts.dashboard title="Transaction History">
    <x-list-card
        title="Transaction History"
        subtitle="Every credit and debit on your wallet ledger."
        search-placeholder="Search transactions..."
        :statuses="collect($types)->mapWithKeys(fn($t) => [$t->value => ucfirst($t->value)])->all()">
        <x-slot:icon><x-icon.calendar class="h-5 w-5" style="color: var(--zone-primary);" /></x-slot:icon>

        @if ($transactions->isEmpty())
            <x-empty-state title="No transaction records found">
                <x-slot:icon><x-icon.calendar class="h-6 w-6" /></x-slot:icon>
            </x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Amount</th>
                            <th>Type</th>
                            <th>Description</th>
                            <th>Balance After</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transactions as $transaction)
                            @php
                                $pill = match ($transaction->type) {
                                    \App\Enums\TransactionType::Deposit => 'pill-violet',
                                    \App\Enums\TransactionType::Purchase => 'pill-green',
                                    \App\Enums\TransactionType::Refund => 'pill-blue',
                                    \App\Enums\TransactionType::Adjustment => 'pill-slate',
                                };
                            @endphp
                            <tr>
                                <td class="table-ref-id">{{ $transaction->id }}</td>
                                <td class="font-semibold text-slate-800">{{ \App\Support\Money::ngnFromUsd((float) $transaction->amount) }}</td>
                                <td><span class="pill {{ $pill }}">{{ ucfirst($transaction->type->value) }}</span></td>
                                <td class="max-w-xs truncate text-slate-600" title="{{ $transaction->description }}">{{ $transaction->description ?: ', ' }}</td>
                                <td class="text-slate-500">{{ \App\Support\Money::ngnFromUsd((float) $transaction->balance_after) }}</td>
                                <td class="text-slate-500">{{ $transaction->created_at->format('M j, Y g:ia') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-6 py-4">
                {{ $transactions->links() }}
            </div>
        @endif
    </x-list-card>
</x-layouts.dashboard>
