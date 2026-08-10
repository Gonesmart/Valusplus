<x-layouts.dashboard title="My Purchases">
    <div class="mb-6 flex items-center gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
            <x-icon.grid class="h-5 w-5" />
        </span>
        <div>
            <h1 class="text-xl font-semibold text-slate-900">My Purchases</h1>
            <p class="text-sm text-slate-500">Digital products you have bought and their account details.</p>
        </div>
    </div>

    @if ($orders->isEmpty())
        <x-empty-state title="No purchases yet">
            <x-slot:icon><x-icon.grid class="h-6 w-6" /></x-slot:icon>
            <a href="{{ route('marketplace.index') }}" class="btn-primary mt-3">Browse the marketplace</a>
        </x-empty-state>
    @else
        <div class="card">
            @foreach ($orders as $order)
                <a href="{{ route('marketplace.purchases.show', $order) }}"
                   class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 py-3 first:border-t-0 first:pt-0 hover:bg-slate-50">
                    <div class="min-w-0">
                        <p class="truncate font-medium text-slate-800">{{ $order->product?->name ?? 'Product' }}</p>
                        <p class="text-xs text-slate-400">{{ $order->product?->vendor?->display_name }} · {{ $order->created_at->format('M j, Y') }}</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="text-sm font-semibold text-slate-700">₦{{ number_format((float) $order->amount_ngn, 2) }}</span>
                        @php($s = $order->status->value)
                        <span @class([
                            'rounded-full px-2 py-0.5 text-[11px] font-medium',
                            'bg-emerald-100 text-emerald-700' => in_array($s, ['held', 'released'], true),
                            'bg-rose-100 text-rose-600' => in_array($s, ['refunded', 'cancelled'], true),
                            'bg-amber-100 text-amber-700' => $s === 'disputed',
                        ])>{{ in_array($s, ['held', 'released'], true) ? 'Delivered' : $order->status->label() }}</span>
                    </div>
                </a>
            @endforeach
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif
</x-layouts.dashboard>
