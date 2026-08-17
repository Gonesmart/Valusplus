<x-layouts.admin title="Deposits">
    <x-admin.page-header title="Deposits" subtitle="Wallet funding · manual verify re-checks the gateway, never credits on trust">
        <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    @php
        $ranges = ['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'all' => 'All time'];
        $activeRange = in_array($range, array_keys($ranges), true) ? $range : 'all';
    @endphp

    <!-- Quick range toggle (KPI band only; the list below keeps its own filters) -->
    <div class="mb-6 flex flex-wrap items-center gap-2">
        @foreach ($ranges as $key => $label)
            <a href="{{ route('admin.deposits.index', ['range' => $key]) }}"
               @class([
                   'rounded-full px-4 py-2 text-sm font-semibold transition',
                   'text-white shadow-sm' => $activeRange === $key,
                   'bg-slate-100 text-slate-600 hover:bg-slate-200' => $activeRange !== $key,
               ])
               @style(['background-color: var(--zone-primary)' => $activeRange === $key])>
                {{ $label }}
            </a>
        @endforeach
    </div>

    <!-- KPI band · amounts are native NGN (deposits arrive in NGN), shown as-is, never USD-converted -->
    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.kpi label="Total Deposits" :value="number_format($kpiTotalDeposits)" chip="in range" delay="0s"
            gradient="#122f29">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Pending" :value="\App\Support\Money::ngn((float) $kpiPendingNgn)" :sub="number_format($kpiPendingCount).' transactions'" chip="awaiting" delay="0.06s"
            gradient="#a38857">
            <x-slot:icon><x-icon.calendar class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Completed" :value="\App\Support\Money::ngn((float) $kpiCompletedNgn)" :sub="number_format($kpiCompletedCount).' transactions'" chip="settled" delay="0.12s"
            gradient="#2a5a4e">
            <x-slot:icon><x-icon.check class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Total Volume" :value="\App\Support\Money::ngn((float) $kpiVolumeNgn)" chip="gross in" delay="0.18s"
            gradient="#8c7146">
            <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <x-list-card search-placeholder="Search reference or email..."
        :statuses="['pending' => 'Pending', 'completed' => 'Completed', 'failed' => 'Failed', 'partially_paid' => 'Partially Paid', 'expired' => 'Expired', 'refunded' => 'Refunded']">
        <x-slot:filters>
            <label class="field-select flex w-auto items-center gap-2 whitespace-nowrap sm:w-auto">
                <input type="checkbox" name="stale" value="1" @checked(request()->boolean('stale')) class="rounded border-slate-300">
                Pending, 30+ days old
            </label>
        </x-slot:filters>

        @if ($deposits->isEmpty())
            <x-empty-state title="No deposits found"><x-slot:icon><x-icon.money-bill class="h-6 w-6" /></x-slot:icon></x-empty-state>
        @else
            {{-- Bulk delete form wraps the table, separate from list-card's own GET
                 filter form above (siblings, not nested). Current filters are carried
                 as hidden fields so "select all matching filters" re-resolves the
                 identical query server-side in bulkConfirm()/bulkApply(). Mirrors the
                 bulk form on admin/services/index.blade.php. --}}
            <form method="POST" action="{{ route('admin.deposits.bulk.confirm') }}" data-bulk-form>
                @csrf
                <input type="hidden" name="search" value="{{ request('search') }}">
                <input type="hidden" name="status" value="{{ request('status') }}">
                <input type="hidden" name="stale" value="{{ request('stale') }}">
                <input type="hidden" name="select_mode" value="page" data-select-mode-input>

                {{-- Bulk toolbar, hidden until at least one row is checked. --}}
                <div class="hidden items-center gap-2 border-b border-slate-100 bg-[var(--zone-accent-soft)] px-6 py-3" data-bulk-toolbar>
                    <span class="text-sm font-medium text-slate-700" data-bulk-selection-summary></span>
                    @if ($deposits->total() > $deposits->count())
                        <button type="button" class="text-sm font-medium underline" style="color: var(--zone-primary);" data-select-all-filtered>
                            Select all {{ number_format($deposits->total()) }} matching these filters
                        </button>
                    @endif
                    <span class="ml-auto flex flex-wrap items-center gap-2">
                        <button type="submit" class="btn-primary" data-bulk-submit="delete">Delete Selected</button>
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="w-10"><input type="checkbox" data-select-all-page aria-label="Select all on this page"></th>
                                <th>ID</th><th>User</th><th>Reference</th><th>Amount</th><th>Method</th><th>Status</th><th>Date</th><th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($deposits as $d)
                                <tr>
                                    <td><input type="checkbox" name="deposit_ids[]" value="{{ $d->id }}" class="row-checkbox" data-row-checkbox></td>
                                    <td class="table-ref-id">{{ $d->id }}</td>
                                    <td class="max-w-[11rem] truncate text-slate-600">{{ $d->user->email }}</td>
                                    <td class="font-mono text-xs">{{ $d->gateway_reference }}</td>
                                    <td class="font-semibold text-slate-800">{{ \App\Support\Money::depositAmount($d->amount_ngn, $d->amount_usd) }}</td>
                                    <td class="text-slate-600">{{ ucwords(str_replace('_', ' ', $d->method->value)) }}</td>
                                    <td><x-deposit-status-badge :status="$d->status" /></td>
                                    <td class="text-slate-500">{{ $d->created_at->format('M j, g:ia') }}</td>
                                    <td class="text-right">
                                        {{-- formaction, not a nested <form>, this row sits inside the outer
                                             bulk-delete form (for the checkbox column), and HTML forms cannot
                                             nest. formaction submits THIS button to its route while reusing the
                                             outer form's method/CSRF token. --}}
                                        @if ($d->status->value === 'pending' && $d->method === \App\Enums\DepositMethod::ManualTransfer)
                                            {{-- Manual bank transfer: no gateway to re-check, the admin reviews
                                                 the uploaded receipt and approves (credits) or rejects. --}}
                                            <div class="flex items-center justify-end gap-2 whitespace-nowrap">
                                                @if ($d->hasReceipt())
                                                    <a href="{{ route('wallet.manual.receipt', $d) }}" target="_blank" rel="noopener" class="text-xs font-medium underline" style="color: var(--zone-primary);">Receipt</a>
                                                @else
                                                    <span class="text-xs font-medium text-amber-600">No receipt</span>
                                                @endif
                                                <button type="submit" formaction="{{ route('admin.deposits.approve', $d) }}" class="btn-primary">Approve</button>
                                                <button type="submit" formaction="{{ route('admin.deposits.reject', $d) }}" class="btn-secondary">Reject</button>
                                            </div>
                                        @elseif ($d->status->value === 'pending' && $d->method !== \App\Enums\DepositMethod::Crypto)
                                            <button type="submit" formaction="{{ route('admin.deposits.verify', $d) }}" class="btn-primary">Verify</button>
                                        @else
                                            <span class="text-xs text-slate-300">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </form>
            <div class="px-6 py-4">{{ $deposits->links() }}</div>
        @endif
    </x-list-card>
</x-layouts.admin>
