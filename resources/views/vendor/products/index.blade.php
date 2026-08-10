<x-layouts.dashboard title="My Products">
    <div class="mb-6 flex items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
                <x-icon.device-phone class="h-5 w-5" />
            </span>
            <div>
                <h1 class="text-xl font-semibold text-slate-900">My Products</h1>
                <p class="text-sm text-slate-500">Your marketplace listings and their stock.</p>
            </div>
        </div>
        <a href="{{ route('vendor.products.create') }}" class="btn-primary shrink-0">Add product</a>
    </div>

    @if ($products->isEmpty())
        <x-empty-state title="No products yet">
            <x-slot:icon><x-icon.device-phone class="h-6 w-6" /></x-slot:icon>
            <a href="{{ route('vendor.products.create') }}" class="btn-primary mt-3">Create your first product</a>
        </x-empty-state>
    @else
        <div class="card">
            @foreach ($products as $product)
                <a href="{{ route('vendor.products.show', $product) }}"
                   class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 py-3 first:border-t-0 first:pt-0 hover:bg-slate-50">
                    <div class="min-w-0">
                        <p class="truncate font-medium text-slate-800">{{ $product->name }}</p>
                        <p class="text-xs text-slate-400">₦{{ number_format((float) $product->price_ngn, 2) }} · {{ $product->inventory_count }} in inventory</p>
                    </div>
                    <span @class([
                        'rounded-full px-2 py-0.5 text-[11px] font-medium',
                        'bg-emerald-100 text-emerald-700' => $product->status->value === 'active',
                        'bg-slate-100 text-slate-500' => $product->status->value !== 'active',
                    ])>{{ $product->status->label() }}</span>
                </a>
            @endforeach
        </div>
        <div class="mt-4">{{ $products->links() }}</div>
    @endif
</x-layouts.dashboard>
