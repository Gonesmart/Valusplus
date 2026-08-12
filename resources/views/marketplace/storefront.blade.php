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
                   class="card group flex gap-4 transition hover:-translate-y-0.5 hover:shadow-lg">
                    {{-- Left rail: small image on top, price beneath it --}}
                    <div class="flex w-20 shrink-0 flex-col gap-2">
                        @if ($src = $product->imageUrl())
                            <img src="{{ $src }}" alt="{{ $product->name }}" loading="lazy" onerror="var f=this.parentElement.querySelector('[data-img-fallback]'); f.classList.remove('hidden'); f.classList.add('flex'); this.remove();" class="h-16 w-20 rounded-[var(--radius-control)] object-cover ring-1 ring-slate-200/60">
                            <div data-img-fallback class="hidden h-16 w-20 items-center justify-center rounded-[var(--radius-control)] bg-slate-50 ring-1 ring-slate-200/60">
                                <x-icon.grid class="h-5 w-5 text-slate-300" />
                            </div>
                        @else
                            <div class="flex h-16 w-20 items-center justify-center rounded-[var(--radius-control)] bg-slate-50 ring-1 ring-slate-200/60">
                                <x-icon.grid class="h-5 w-5 text-slate-300" />
                            </div>
                        @endif
                        <span class="text-sm font-bold text-slate-900">₦{{ number_format((float) $product->price_ngn, 2) }}</span>
                    </div>

                    {{-- Right: details --}}
                    <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-slate-900">{{ $product->name }}</p>
                            <p class="mt-0.5 flex items-center gap-1 text-xs text-slate-400">
                                <x-icon.shield-check class="h-3.5 w-3.5 shrink-0 text-emerald-500" />
                                <span class="truncate">{{ $product->vendor->display_name }} · {{ $product->category->name }}</span>
                            </p>
                        </div>
                        <p class="line-clamp-2 text-xs text-slate-500">{{ $product->description }}</p>
                        <div class="mt-auto flex items-center justify-between gap-2 pt-1">
                            <span class="flex items-center gap-1.5 text-[11px] font-medium text-emerald-600">
                                <span class="inline-block h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                {{ $product->isWholesale() ? (int) ($product->external_stock_count ?? 0) : $product->available_count }} in stock
                            </span>
                            <span class="rounded-[var(--radius-control)] bg-black px-3 py-1.5 text-xs font-semibold text-white transition group-hover:bg-pine group-hover:-translate-y-0.5 group-hover:shadow-md group-active:translate-y-0 group-active:scale-[0.98]">View</span>
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-6">{{ $products->links() }}</div>
    @endif
</x-layouts.dashboard>
