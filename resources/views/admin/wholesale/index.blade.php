<x-layouts.admin title="Wholesale">
    <x-admin.page-header title="Wholesale reselling" subtitle="Import a supplier's catalogue into the marketplace — you choose exactly what shows">
        <x-slot:icon><x-icon.grid class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    @if (session('status'))
        <div class="fade-in mb-6 rounded-[var(--radius-card)] px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-inset ring-emerald-200" style="background:#ecfdf5;">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="fade-in mb-6 rounded-[var(--radius-card)] px-4 py-3 text-sm font-medium text-rose-800 ring-1 ring-inset ring-rose-200" style="background:#fef2f2;">{{ session('error') }}</div>
    @endif

    <div class="mb-6 rounded-[var(--radius-card)] border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
        <span class="font-semibold">Nothing shows automatically.</span> Only products you import (from an allowed category) go live, owned by the <span class="font-medium">{{ \App\Support\WholesaleSupply::DISPLAY_NAME }}</span> vendor. Keep imports to accounts you're legally allowed to resell.
    </div>

    {{-- Setup: API key + sync + balance --}}
    <div class="accent-card fade-in mb-6">
        <h2 class="text-base font-semibold text-slate-900">{{ $providerLabel }} connection</h2>
        <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
            <form method="POST" action="{{ route('admin.wholesale.key') }}" class="space-y-2">
                @csrf
                <label for="api_key" class="field-label">API key</label>
                <input id="api_key" type="password" name="api_key" autocomplete="off"
                       placeholder="{{ $apiKeyHint ? 'Current: '.$apiKeyHint.', paste to replace' : 'Paste your API key' }}" class="field-input">
                @error('api_key') <p class="field-error">{{ $message }}</p> @enderror
                <button type="submit" class="btn-secondary">Save key</button>
            </form>
            <div class="flex flex-col justify-between gap-3">
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('admin.wholesale.sync') }}">@csrf
                        <button type="submit" class="btn-primary">Sync catalogue</button>
                    </form>
                    <form method="POST" action="{{ route('admin.wholesale.balance') }}">@csrf
                        <button type="submit" class="btn-secondary">Check balance</button>
                    </form>
                </div>
                @if ($syncStatus)
                    <p class="text-xs text-slate-500">
                        Last sync:
                        <span class="font-medium {{ ($syncStatus['state'] ?? '') === 'error' ? 'text-rose-600' : (($syncStatus['state'] ?? '') === 'success' ? 'text-emerald-600' : 'text-amber-600') }}">
                            {{ $syncStatus['state'] ?? 'unknown' }}
                        </span> — {{ $syncStatus['message'] ?? '' }}
                    </p>
                @else
                    <p class="text-xs text-slate-400">Save your key, then Sync catalogue to pull categories and products.</p>
                @endif
            </div>
        </div>
    </div>

    {{-- Categories allowlist --}}
    <div class="accent-card fade-in mb-6">
        <h2 class="text-base font-semibold text-slate-900">Categories <span class="text-sm font-normal text-slate-400">— allow before importing</span></h2>
        @if ($categories->isEmpty())
            <p class="mt-3 text-sm text-slate-400">No categories yet. Run a sync.</p>
        @else
            <div class="mt-4 flex flex-wrap gap-2">
                @foreach ($categories as $cat)
                    <form method="POST" action="{{ route('admin.wholesale.categories.toggle', $cat) }}">
                        @csrf @method('PUT')
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold ring-1 transition {{ $cat->is_allowed ? 'bg-emerald-100 text-emerald-700 ring-emerald-200 hover:bg-emerald-200' : 'bg-slate-100 text-slate-500 ring-slate-200 hover:bg-slate-200' }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $cat->is_allowed ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                            {{ $cat->name }}
                        </button>
                    </form>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-slate-400">Green = allowed (its products can be imported). Click to toggle.</p>
        @endif
    </div>

    {{-- Products --}}
    <div class="accent-card fade-in">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-semibold text-slate-900">Products</h2>
            <form method="GET" class="flex flex-wrap gap-2">
                <select name="category" class="field-input sm:w-48" onchange="this.form.submit()">
                    <option value="">All categories</option>
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->external_id }}" @selected($categoryFilter === $cat->external_id)>{{ $cat->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="q" value="{{ $search }}" placeholder="Search products…" class="field-input sm:w-56">
                <button type="submit" class="btn-secondary">Filter</button>
            </form>
        </div>

        <div class="mt-4 space-y-3">
            @forelse ($products as $p)
                @php($allowed = $allowedIds->contains($p->category_external_id))
                <div class="rounded-[var(--radius-control)] border border-slate-200 p-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-slate-900">{{ $p->name }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                Cost ₦{{ number_format((float) $p->cost_ngn, 2) }} ·
                                {{ $p->in_stock ? $p->stock_count.' in stock' : 'out of stock' }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($p->is_excluded)
                                <span class="pill pill-rose">Excluded</span>
                            @elseif ($p->is_imported)
                                <span class="pill pill-green">Live · ₦{{ number_format((float) optional($p->product)->price_ngn, 2) }}</span>
                            @endif
                        </div>
                    </div>

                    @if ($p->is_excluded)
                        <form method="POST" action="{{ route('admin.wholesale.products.unexclude', $p) }}" class="mt-3">
                            @csrf
                            <button type="submit" class="text-sm font-medium text-pine hover:underline">Allow importing again</button>
                        </form>
                    @elseif (! $allowed)
                        <p class="mt-3 text-xs text-amber-600">Allow the "{{ optional($categories->firstWhere('external_id', $p->category_external_id))->name ?? 'category' }}" category above to import this.</p>
                    @else
                        <form method="POST" action="{{ route('admin.wholesale.products.import', $p) }}" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-[1fr_auto_auto] sm:items-end">
                            @csrf
                            <div>
                                <label class="field-label">Marketplace category</label>
                                <select name="category_id" class="field-input" required>
                                    <option value="">Choose…</option>
                                    @foreach ($marketplaceCategories as $mc)
                                        <option value="{{ $mc->id }}" @selected(optional($p->product)->category_id == $mc->id)>{{ $mc->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="field-label">Our price (₦)</label>
                                <input type="number" step="0.01" min="1" name="price_ngn" class="field-input sm:w-32"
                                       value="{{ optional($p->product)->price_ngn ?? round((float) $p->cost_ngn * (1 + $defaultMarkup / 100), 2) }}" required>
                            </div>
                            <button type="submit" class="btn-primary">{{ $p->is_imported ? 'Update' : 'Import' }}</button>
                            <label class="flex items-start gap-2 text-xs text-slate-600 sm:col-span-3">
                                <input type="checkbox" name="rights_attested" value="1" class="mt-0.5 rounded border-slate-300 text-pine focus:ring-pine" required @checked($p->is_imported)>
                                I'm authorised to resell these accounts (<a href="{{ route('policy') }}" target="_blank" class="text-pine underline">Anti-Fraud Policy</a>).
                            </label>
                        </form>
                        <form method="POST" action="{{ route('admin.wholesale.products.exclude', $p) }}" class="mt-2"
                              onsubmit="return confirm('Exclude this product? It will be hidden and blocked from future syncs.')">
                            @csrf @method('DELETE')
                            <button type="submit" class="text-xs font-medium text-rose-600 hover:text-rose-700">{{ $p->is_imported ? 'Remove from store & exclude' : 'Exclude' }}</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="py-6 text-center text-sm text-slate-400">No products yet. Allow a category and run a sync.</p>
            @endforelse
        </div>

        <div class="mt-4">{{ $products->links() }}</div>
    </div>
</x-layouts.admin>
