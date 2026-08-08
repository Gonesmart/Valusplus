<x-layouts.admin title="Rentals">
    <x-admin.page-header title="Rentals" subtitle="Every number order across all users · real supplier names">
        <x-slot:icon><x-icon.device-phone class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <!-- KPI band · counts from the same source as P&L and the Analytics donut -->
    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.kpi label="Total Rentals" :value="number_format($kpiTotal)" chip="all orders" delay="0s"
            gradient="linear-gradient(135deg,#0d1b71 0%,#1e2a8a 100%)">
            <x-slot:icon><x-icon.device-phone class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Successful" :value="number_format($kpiSuccessful)" chip="received" delay="0.06s"
            gradient="linear-gradient(135deg,#059669 0%,#047857 100%)">
            <x-slot:icon><x-icon.check class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Cancelled" :value="number_format($kpiCancelled)" chip="cancelled" delay="0.12s"
            gradient="linear-gradient(135deg,#d97706 0%,#b45309 100%)">
            <x-slot:icon><x-icon.history class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Refunded" :value="number_format($kpiRefunded)" chip="refunded" delay="0.18s"
            gradient="linear-gradient(135deg,#5C1A2E 0%,#431322 100%)">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <x-list-card search-placeholder="Search phone, email or service..." :statuses="$statuses">
        @if ($orders->isEmpty())
            <x-empty-state title="No rentals found"><x-slot:icon><x-icon.device-phone class="h-6 w-6" /></x-slot:icon></x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr><th>ID</th><th>User</th><th>Service</th><th>Number</th><th>Price</th><th>Status</th><th>Date</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $o)
                            <tr>
                                <td class="table-ref-id">{{ $o->id }}</td>
                                <td class="max-w-[11rem] truncate text-slate-600">{{ $o->user->email }}</td>
                                <td class="font-medium text-slate-800">{{ $o->service->name }}</td>
                                <td class="font-mono text-xs">{{ $o->phone_number }}</td>
                                <td class="font-semibold text-slate-800">{{ \App\Support\Money::ngn($toNgn((float) $o->user_price)) }}</td>
                                <td><x-order-status-badge :status="$o->status" /></td>
                                <td class="text-slate-500">{{ $o->created_at->format('M j, g:ia') }}</td>
                                <td>
                                    @if ($o->status === \App\Enums\OrderStatus::Pending)
                                        <form method="POST" action="{{ route('admin.rentals.cancel', $o) }}">
                                            @csrf
                                            <button type="submit" class="btn-secondary">Cancel</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-6 py-4">{{ $orders->links() }}</div>
        @endif
    </x-list-card>
</x-layouts.admin>
