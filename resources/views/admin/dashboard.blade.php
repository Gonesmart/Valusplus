@php
    use App\Enums\TransactionType;
    $txTint = [
        'deposit' => ['bg' => '#7c3aed', 'pill' => 'pill-violet'],
        'purchase' => ['bg' => '#059669', 'pill' => 'pill-green'],
        'refund' => ['bg' => '#0d1b71', 'pill' => 'pill-blue'],
        'adjustment' => ['bg' => '#d97706', 'pill' => 'pill-amber'],
    ];
@endphp
<x-layouts.admin title="Overview">
    <x-admin.page-header title="Overview" subtitle="Business at a glance · all money in USD, NGN alongside">
        <x-slot:icon><x-icon.grid class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <!-- Pending deposits alert -->
    @if ($pendingDeposits > 0)
        <a href="{{ route('admin.deposits.index', ['status' => 'pending']) }}"
           class="fade-in mb-6 flex items-center justify-between gap-3 rounded-[var(--radius-card)] px-5 py-4 ring-1 ring-inset ring-amber-200 transition hover:brightness-95"
           style="background: #fffbeb;">
            <div class="flex items-center gap-4">
                <span class="flex h-11 w-11 items-center justify-center rounded-[var(--radius-control)] text-white" style="background: #f59e0b;">
                    <x-icon.money-bill class="h-5 w-5" />
                </span>
                <div>
                    <p class="font-bold text-amber-900">{{ $pendingDeposits }} deposit{{ $pendingDeposits === 1 ? '' : 's' }} awaiting confirmation</p>
                    <p class="text-sm text-amber-700">Review and verify with the gateway</p>
                </div>
            </div>
            <span class="btn-primary" style="background: #f59e0b;">Check &rarr;</span>
        </a>
    @endif

    <!-- KPI cards -->
    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.kpi label="Total Users" :value="number_format($totalUsers)" chip="customers" delay="0s"
            gradient="#122f29">
            <x-slot:icon><x-icon.users class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Total Revenue" :value="\App\Support\Money::ngn($toNgn($totalRevenue))" chip="revenue" delay="0.06s"
            gradient="#8c7146">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Total Profit" :value="\App\Support\Money::ngn($toNgn($totalProfit))" chip="net" delay="0.12s"
            gradient="#2a5a4e">
            <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Active Rentals" :value="number_format($activeRentals)" chip="live" delay="0.18s"
            gradient="#a38857">
            <x-slot:icon><x-icon.device-phone class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <!-- Marketplace band (only once the module is live) -->
    @if ($marketplace)
        <div class="mt-8">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="section-title"><span class="section-title-icon"><x-icon.grid class="h-4 w-4" /></span> Marketplace</h2>
                <div class="flex items-center gap-3 text-xs font-semibold">
                    <a href="{{ route('admin.marketplace.disputes.index') }}" style="color: var(--zone-accent);">Disputes</a>
                    <a href="{{ route('admin.marketplace.payouts.index') }}" style="color: var(--zone-accent);">Payouts</a>
                </div>
            </div>

            <!-- Money (native NGN, never USD-converted) -->
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
                <x-admin.kpi label="Sales Volume" :value="\App\Support\Money::ngn($marketplace['sales'])" chip="delivered" gradient="#122f29">
                    <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
                </x-admin.kpi>
                <x-admin.kpi label="Commission Earned" :value="\App\Support\Money::ngn($marketplace['commission'])" chip="released" delay="0.06s" gradient="#8c7146">
                    <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
                </x-admin.kpi>
                <x-admin.kpi label="Held in Protection" :value="\App\Support\Money::ngn($marketplace['held'])" chip="owed to vendors" delay="0.12s" gradient="#2a5a4e">
                    <x-slot:icon><x-icon.shield-check class="h-5 w-5" /></x-slot:icon>
                </x-admin.kpi>
                <x-admin.kpi label="Pending Payouts" :value="\App\Support\Money::ngn($marketplace['pendingPayoutsNgn'])" :chip="$marketplace['pendingPayoutCount'].' request'.($marketplace['pendingPayoutCount'] === 1 ? '' : 's')" delay="0.18s" gradient="#a38857">
                    <x-slot:icon><x-icon.wallet class="h-5 w-5" /></x-slot:icon>
                </x-admin.kpi>
            </div>

            <!-- Counts -->
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="card text-center">
                    <p class="text-xs text-slate-400">Orders</p>
                    <p class="mt-0.5 text-lg font-bold text-slate-900">{{ number_format($marketplace['orders']) }}</p>
                </div>
                <div class="card text-center">
                    <p class="text-xs text-slate-400">Active vendors</p>
                    <p class="mt-0.5 text-lg font-bold text-slate-900">{{ number_format($marketplace['vendors']) }}</p>
                </div>
                <div class="card text-center">
                    <p class="text-xs text-slate-400">Live products</p>
                    <p class="mt-0.5 text-lg font-bold text-slate-900">{{ number_format($marketplace['products']) }}</p>
                </div>
                <a href="{{ route('admin.marketplace.disputes.index') }}"
                   class="card text-center transition hover:-translate-y-0.5 hover:shadow-lg {{ $marketplace['activeDisputes'] > 0 ? 'ring-1 ring-rose-200' : '' }}">
                    <p class="text-xs text-slate-400">Active disputes</p>
                    <p class="mt-0.5 text-lg font-bold {{ $marketplace['activeDisputes'] > 0 ? 'text-rose-600' : 'text-slate-900' }}">{{ number_format($marketplace['activeDisputes']) }}</p>
                </a>
            </div>
        </div>
    @endif

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Recent transactions (activity list) -->
        <div class="accent-card fade-in">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="section-title"><span class="section-title-icon"><x-icon.calendar class="h-4 w-4" /></span> Recent Transactions</h2>
                <a href="{{ route('admin.transactions.index') }}" class="text-xs font-semibold" style="color: var(--zone-accent);">View all</a>
            </div>
            <div class="space-y-1">
                @forelse ($recentTransactions as $t)
                    @php($tint = $txTint[$t->type->value] ?? ['bg' => '#64748b', 'pill' => 'pill-slate'])
                    <div class="activity-row">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="activity-avatar" style="background: {{ $tint['bg'] }};">{{ strtoupper(substr($t->user->name, 0, 2)) }}</span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-slate-800">{{ $t->user->email }}</p>
                                <p class="truncate text-xs text-slate-400">{{ ucfirst($t->type->value) }} · {{ $t->created_at->diffForHumans() }}</p>
                            </div>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-bold text-slate-800">{{ \App\Support\Money::ngn($toNgn((float) $t->amount)) }}</p>
                            <span class="pill {{ $tint['pill'] }}">{{ ucfirst($t->type->value) }}</span>
                        </div>
                    </div>
                @empty
                    <p class="py-8 text-center text-sm text-slate-400">No transactions yet.</p>
                @endforelse
            </div>
        </div>

        <!-- Recent rentals -->
        <div class="accent-card fade-in">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="section-title"><span class="section-title-icon"><x-icon.history class="h-4 w-4" /></span> Recent Rentals</h2>
                <a href="{{ route('admin.reports.index') }}" class="text-xs font-semibold" style="color: var(--zone-accent);">P&amp;L report</a>
            </div>
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead><tr><th>Service</th><th>User</th><th>Status</th><th>Profit</th></tr></thead>
                    <tbody>
                        @forelse ($recentOrders as $o)
                            <tr>
                                <td class="font-medium text-slate-800">{{ $o->service->name }}</td>
                                <td class="max-w-[9rem] truncate text-slate-500">{{ $o->user->email }}</td>
                                <td><x-order-status-badge :status="$o->status" /></td>
                                <td class="font-semibold {{ (float) $o->profit < 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                                    {{ (float) $o->profit < 0 ? '-' : '' }}{{ \App\Support\Money::ngn($toNgn(abs((float) $o->profit))) }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-6 py-6 text-center text-slate-400">No rentals yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-layouts.admin>
