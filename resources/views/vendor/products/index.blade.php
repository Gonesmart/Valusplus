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
        <div class="card divide-y divide-slate-100 !py-1">
            @foreach ($products as $product)
                <div class="flex items-center justify-between gap-3 py-2.5">
                    <a href="{{ route('vendor.products.show', $product) }}" class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-slate-800">{{ $product->name }}</p>
                        <p class="text-xs text-slate-400">₦{{ number_format((float) $product->price_ngn, 2) }} · {{ $product->inventory_count }} in inventory</p>
                    </a>
                    <span class="pill {{ $product->status->pill() }} shrink-0">{{ $product->status->label() }}</span>
                    <a href="{{ route('vendor.products.show', $product) }}"
                       class="shrink-0 rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-200">Edit</a>
                </div>
            @endforeach
        </div>
        <div class="mt-4">{{ $products->links() }}</div>
    @endif
</x-layouts.dashboard>
