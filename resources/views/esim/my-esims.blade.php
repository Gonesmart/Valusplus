<x-layouts.dashboard title="My eSIMs">
    <div class="mb-6 flex items-center gap-3">
        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-pine/10 text-pine">
            <x-icon.device-phone class="h-5 w-5" />
        </span>
        <div>
            <h1 class="text-xl font-semibold text-slate-900">My eSIMs</h1>
            <p class="text-sm text-slate-500">Your purchased data plans and installation details.</p>
        </div>
    </div>

    @if ($orders->isEmpty())
        <x-empty-state title="No eSIMs yet">
            <x-slot:icon><x-icon.device-phone class="h-6 w-6" /></x-slot:icon>
            <a href="{{ route('esim.index') }}" class="btn-primary mt-3">Browse eSIM plans</a>
        </x-empty-state>
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            @foreach ($orders as $order)
                <a href="{{ route('esim.orders.show', $order) }}"
                   class="card flex flex-col gap-3 transition hover:-translate-y-0.5 hover:shadow-lg">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-slate-900">{{ $order->plan?->country_name ?? $order->plan?->region ?? $order->plan?->name }}</p>
                            <p class="truncate text-xs text-slate-400">{{ $order->plan?->name }}</p>
                        </div>
                        @php($s = $order->status)
                        <span @class([
                            'shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium',
                            'bg-emerald-100 text-emerald-700' => $s === \App\Enums\EsimOrderStatus::Completed,
                            'bg-amber-100 text-amber-700' => in_array($s, [\App\Enums\EsimOrderStatus::Pending, \App\Enums\EsimOrderStatus::Provisioning], true),
                            'bg-rose-100 text-rose-600' => in_array($s, [\App\Enums\EsimOrderStatus::Failed, \App\Enums\EsimOrderStatus::Refunded, \App\Enums\EsimOrderStatus::Cancelled], true),
                        ])>{{ $order->status->customerLabel() }}</span>
                    </div>
                    <div class="flex items-end justify-between text-sm">
                        <span class="text-slate-500">{{ $order->created_at->format('M j, Y') }}</span>
                        <span class="font-semibold text-slate-900">{{ \App\Support\Money::ngnFromUsd((float) $order->amount_paid) }}</span>
                    </div>
                    @if ($order->profile?->iccid)
                        <p class="font-mono text-[11px] text-slate-400">ICCID {{ $order->profile->iccid }}</p>
                    @endif
                </a>
            @endforeach
        </div>

        <div class="mt-6">{{ $orders->links() }}</div>
    @endif
</x-layouts.dashboard>
