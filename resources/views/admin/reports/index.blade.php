<x-layouts.admin title="Profit & Loss">
    <x-admin.page-header title="Profit & Loss" subtitle='USD accounting · "cost eaten" is the provider cost never recovered on failed orders'>
        <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
        <x-admin.kpi label="Gross Profit" :value="\App\Support\Money::ngn($toNgn($grossProfit))" sub="from completed orders" chip="earned" delay="0s"
            gradient="linear-gradient(135deg,#059669 0%,#047857 100%)">
            <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Cost Eaten (failed orders)" :value="'-'.\App\Support\Money::ngn($toNgn($costEaten))" sub="provider cost not recovered" chip="loss" delay="0.06s"
            gradient="linear-gradient(135deg,#e11d48 0%,#9f1239 100%)">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Net Profit" :value="($netProfit < 0 ? '-' : '').\App\Support\Money::ngn($toNgn(abs($netProfit)))" sub="gross − eaten" chip="net" delay="0.12s"
            gradient="linear-gradient(135deg,#5C1A2E 0%,#431322 100%)">
            <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <!-- Order status split -->
    <div class="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-3">
        <div class="accent-card fade-in flex items-center justify-between">
            <div><p class="text-sm text-slate-500">Completed</p><p class="mt-1 text-2xl font-bold text-emerald-600">{{ number_format($completedCount) }}</p></div>
            <span class="section-title-icon" style="background-color:#ecfdf5;color:#059669;"><x-icon.check-circle class="h-4 w-4" /></span>
        </div>
        <div class="accent-card fade-in flex items-center justify-between">
            <div><p class="text-sm text-slate-500">Failed / refunded</p><p class="mt-1 text-2xl font-bold text-rose-600">{{ number_format($failedCount) }}</p></div>
            <span class="section-title-icon" style="background-color:#fff1f2;color:#e11d48;"><x-icon.refresh class="h-4 w-4" /></span>
        </div>
        <div class="accent-card fade-in flex items-center justify-between">
            <div><p class="text-sm text-slate-500">Pending</p><p class="mt-1 text-2xl font-bold text-amber-600">{{ number_format($pendingCount) }}</p></div>
            <span class="section-title-icon" style="background-color:#fffbeb;color:#d97706;"><x-icon.clock class="h-4 w-4" /></span>
        </div>
    </div>

    <!-- Per-provider breakdown (REAL supplier names — admin only) -->
    <div class="mt-6 accent-card fade-in p-0">
        <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
            <h2 class="section-title"><span class="section-title-icon"><x-icon.device-phone class="h-4 w-4" /></span> By Provider</h2>
            <span class="pill pill-rose">real supplier names</span>
        </div>
        <div class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr><th>Provider</th><th>Orders</th><th>Gross Profit</th><th>Cost Eaten</th><th>Net</th></tr>
                </thead>
                <tbody>
                    @forelse ($byProvider as $row)
                        <tr>
                            <td class="font-semibold text-slate-800">
                                <a href="{{ route('admin.reports.show', $row['key']) }}" class="hover:underline" style="color: var(--zone-primary);">
                                    {{ $row['provider'] }}
                                </a>
                            </td>
                            <td class="text-slate-600">{{ number_format($row['orders']) }}</td>
                            <td class="font-medium text-emerald-600">{{ \App\Support\Money::ngn($toNgn($row['gross'])) }}</td>
                            <td class="font-medium text-rose-600">-{{ \App\Support\Money::ngn($toNgn($row['eaten'])) }}</td>
                            <td class="font-bold {{ $row['net'] < 0 ? 'text-rose-600' : 'text-slate-900' }}">
                                {{ $row['net'] < 0 ? '-' : '' }}{{ \App\Support\Money::ngn($toNgn(abs($row['net']))) }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-6 py-6 text-center text-slate-400">No orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.admin>
