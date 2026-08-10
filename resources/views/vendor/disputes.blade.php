<x-layouts.dashboard title="Disputes">
    <div class="mb-6 flex items-center gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
            <x-icon.shield-check class="h-5 w-5" />
        </span>
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Disputes</h1>
            <p class="text-sm text-slate-500">Orders a buyer has raised a problem with. Our team reviews and decides.</p>
        </div>
    </div>

    @if ($disputes->isEmpty())
        <x-empty-state title="No disputes">
            <x-slot:icon><x-icon.shield-check class="h-6 w-6" /></x-slot:icon>
            When a buyer reports a problem with an order, it appears here while we review it.
        </x-empty-state>
    @else
        <div class="card">
            <div class="overflow-x-auto">
                <table class="data-table w-full">
                    <thead>
                        <tr><th>Order</th><th>Product</th><th>Reason</th><th>Status</th><th>Opened</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($disputes as $dispute)
                            <tr>
                                <td class="text-slate-400">#{{ $dispute->order_id }}</td>
                                <td class="text-sm text-slate-700">{{ $dispute->order?->product?->name }}</td>
                                <td class="max-w-sm text-sm text-slate-600">{{ \Illuminate\Support\Str::limit($dispute->reason, 90) }}</td>
                                <td>
                                    @php($cls = match ($dispute->status->value) {
                                        'resolved_release' => 'bg-emerald-100 text-emerald-700',
                                        'resolved_refund' => 'bg-rose-100 text-rose-600',
                                        default => 'bg-amber-100 text-amber-700',
                                    })
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $cls }}">{{ $dispute->status->label() }}</span>
                                </td>
                                <td class="text-xs text-slate-400">{{ $dispute->created_at->format('M j, Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $disputes->links() }}</div>
        </div>
    @endif
</x-layouts.dashboard>
