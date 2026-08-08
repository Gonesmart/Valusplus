<x-layouts.admin title="Transactions">
    <x-admin.page-header title="Transaction Ledger" subtitle="Read-only · every wallet mutation across all users">
        <x-slot:icon><x-icon.calendar class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <!-- KPI band -->
    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.kpi label="Total Transactions" :value="number_format($kpiTotalTx)" chip="ledger rows" delay="0s"
            gradient="linear-gradient(135deg,#5C1A2E 0%,#431322 100%)">
            <x-slot:icon><x-icon.calendar class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Purchases" :value="number_format($kpiPurchases)" chip="orders" delay="0.06s"
            gradient="linear-gradient(135deg,#059669 0%,#047857 100%)">
            <x-slot:icon><x-icon.device-phone class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Deposits" :value="number_format($kpiDeposits)" chip="funding" delay="0.12s"
            gradient="linear-gradient(135deg,#0d1b71 0%,#1e2a8a 100%)">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Refunds" :value="number_format($kpiRefunds)" chip="reversed" delay="0.18s"
            gradient="linear-gradient(135deg,#d97706 0%,#b45309 100%)">
            <x-slot:icon><x-icon.history class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <x-list-card search-placeholder="Search description or email..."
        :statuses="collect($types)->mapWithKeys(fn($t) => [$t->value => ucfirst($t->value)])->all()">

        @if ($transactions->isEmpty())
            <x-empty-state title="No transactions found"><x-slot:icon><x-icon.calendar class="h-6 w-6" /></x-slot:icon></x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr><th>ID</th><th>User</th><th>Type</th><th>Amount</th><th>Balance After</th><th>Description</th><th>Date</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($transactions as $t)
                            @php
                                $pill = match ($t->type->value) {
                                    'deposit' => 'pill-violet', 'purchase' => 'pill-green',
                                    'refund' => 'pill-blue', 'adjustment' => 'pill-amber', default => 'pill-slate',
                                };
                            @endphp
                            <tr>
                                <td class="table-ref-id">{{ $t->id }}</td>
                                <td class="max-w-[11rem] truncate text-slate-600">{{ $t->user->email }}</td>
                                <td><span class="pill {{ $pill }}">{{ ucfirst($t->type->value) }}</span></td>
                                <td class="font-semibold text-slate-800">{{ \App\Support\Money::ngn($toNgn((float) $t->amount)) }}</td>
                                <td class="text-slate-500">{{ \App\Support\Money::ngn($toNgn((float) $t->balance_after)) }}</td>
                                <td class="max-w-sm truncate text-slate-600" title="{{ $t->description }}">{{ $t->description ?: '—' }}</td>
                                <td class="text-slate-500">{{ $t->created_at->format('M j, g:ia') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-6 py-4">{{ $transactions->links() }}</div>
        @endif
    </x-list-card>
</x-layouts.admin>
