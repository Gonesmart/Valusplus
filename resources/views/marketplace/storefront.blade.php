<x-layouts.dashboard title="Marketplace">
    <div class="mb-6 flex items-center gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
            <x-icon.grid class="h-5 w-5" />
        </span>
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Marketplace</h1>
            <p class="text-sm text-slate-500">Digital products from verified vendors. Buyer protection on every order.</p>
        </div>
    </div>

    <form method="GET" class="card mb-6 flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="min-w-0 flex-1">
            <label for="category" class="field-label">Category</label>
            <select id="category" name="category" class="field-input" onchange="this.form.submit()">
                <option value="">All categories</option>
                @foreach ($categories as $cat)
                    <option value="{{ $cat->slug }}" @selected($category === $cat->slug)>{{ $cat->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-0 flex-1">
            <label for="search" class="field-label">Search</label>
            <input id="search" name="search" type="text" value="{{ $search }}" placeholder="Product name..." class="field-input">
        </div>
        <button type="submit" class="btn-primary shrink-0">Search</button>
    </form>

    @if ($products->isEmpty())
        <x-empty-state title="No products found">
            <x-slot:icon><x-icon.grid class="h-6 w-6" /></x-slot:icon>
            Check back soon, vendors are adding products.
        </x-empty-state>
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($products as $product)
                <a href="{{ route('marketplace.show', $product) }}"
                   class="card group flex flex-col gap-3 transition hover:-translate-y-0.5 hover:shadow-lg">
                    @if ($product->image_path)
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->image_path) }}" alt="{{ $product->name }}" class="-mx-1 -mt-1 mb-1 h-24 w-full rounded-[var(--radius-control)] bg-slate-50 object-contain p-2 ring-1 ring-slate-200/60">
                    @endif
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-slate-900">{{ $product->name }}</p>
                            <p class="mt-0.5 flex items-center gap-1 text-xs text-slate-400">
                                <x-icon.shield-check class="h-3.5 w-3.5 shrink-0 text-emerald-500" />
                                <span class="truncate">{{ $product->vendor->display_name }} · {{ $product->category->name }}</span>
                            </p>
                        </div>
                    </div>
                    <p class="line-clamp-2 text-sm text-slate-500">{{ $product->description }}</p>
                    <div class="flex items-center gap-1.5 text-[11px] font-medium text-emerald-600">
                        <span class="inline-block h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                        {{ $product->available_count }} in stock
                    </div>
                    <div class="mt-auto flex items-center justify-between">
                        <span class="text-lg font-bold text-slate-900">₦{{ number_format((float) $product->price_ngn, 2) }}</span>
                        <span class="rounded-[var(--radius-control)] bg-black px-3 py-1.5 text-sm font-semibold text-white transition group-hover:bg-pine group-hover:-translate-y-0.5 group-hover:shadow-md group-active:translate-y-0 group-active:scale-[0.98]">View</span>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-6">{{ $products->links() }}</div>
    @endif
</x-layouts.dashboard>
