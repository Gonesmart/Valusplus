<x-layouts.admin title="P&L · {{ $providerLabel }}">
    <x-admin.page-header :title="$providerLabel" subtitle="Order-level detail — which orders ate cost, and did the provider actually keep the money?">
        <x-slot:icon><x-icon.device-phone class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="mb-4">
        <a href="{{ route('admin.reports.index') }}" class="text-sm text-slate-500 hover:text-slate-700">&larr; Back to Profit &amp; Loss</a>
    </div>

    <x-list-card search-placeholder="Search phone or service..." :statuses="$statuses">
        @if ($orders->isEmpty())
            <x-empty-state title="No orders found"><x-slot:icon><x-icon.device-phone class="h-6 w-6" /></x-slot:icon></x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Service</th>
                            <th>Country</th>
                            <th>Cost</th>
                            <th>User Price</th>
                            <th>Profit</th>
                            <th>Status</th>
                            <th>Provider Refunded</th>
                            <th>Provider Cancelled</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $o)
                            <tr>
                                <td class="text-slate-500">{{ $o->created_at->format('M j, g:ia') }}</td>
                                <td class="font-medium text-slate-800">{{ $o->service->name }}</td>
                                <td class="text-slate-600">{{ $o->country->name }}</td>
                                <td class="font-mono text-xs">${{ number_format((float) $o->cost, 4) }}</td>
                                <td class="font-mono text-xs">${{ number_format((float) $o->user_price, 4) }}</td>
                                <td class="font-mono text-xs font-semibold {{ (float) $o->profit < 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                                    {{ (float) $o->profit < 0 ? '-' : '' }}${{ number_format(abs((float) $o->profit), 4) }}
                                </td>
                                <td><x-order-status-badge :status="$o->status" /></td>
                                <td>
                                    @if ($o->provider_refunded)
                                        <span class="pill pill-green">Yes</span>
                                    @else
                                        <span class="pill pill-rose">No</span>
                                    @endif
                                </td>
                                <td>
                                    @if (is_null($o->provider_cancelled))
                                        <span class="pill pill-slate">—</span>
                                    @elseif ($o->provider_cancelled)
                                        <span class="pill pill-green">Yes</span>
                                    @else
                                        <span class="pill pill-rose">No</span>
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
