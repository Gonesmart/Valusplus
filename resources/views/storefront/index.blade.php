<x-layouts.dashboard title="Buy a Number">
    <div class="mx-auto max-w-5xl">
        <div class="mb-6">
            <h1 class="text-xl font-bold text-slate-900">Buy a Number</h1>
            <p class="text-sm text-slate-500">Pick a country and service, we automatically use the best available option. One price, no guesswork.</p>
        </div>

        {{-- Country + service filter. GET so the selection is shareable/bookmarkable
             and survives a Buy error redirect. --}}
        <form method="GET" action="{{ route('dashboard') }}" class="mb-6 flex flex-wrap items-end gap-3">
            <label class="block">
                <span class="field-label">Country</span>
                <select name="country" class="field-select sm:w-56" onchange="this.form.submit()">
                    @forelse ($countries as $c)
                        <option value="{{ $c }}" @selected($selectedCountry === $c)>{{ $c }}</option>
                    @empty
                        <option value="">No countries available</option>
                    @endforelse
                </select>
            </label>
            <label class="block flex-1">
                <span class="field-label">Search service</span>
                <input type="text" name="q" value="{{ $search }}" placeholder="WhatsApp, Telegram, Google…" class="field-input w-full">
            </label>
            <button type="submit" class="btn-primary">Search</button>
        </form>

        @if ($items->isEmpty())
            <div class="rounded-[var(--radius-control)] border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
                <p class="text-sm font-medium text-slate-600">No services available here yet</p>
                <p class="mt-1 text-xs text-slate-400">Try another country, or check back soon.</p>
            </div>
        @else
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($items as $item)
                    <div class="flex items-center justify-between gap-3 rounded-[var(--radius-control)] border border-slate-200 bg-white px-4 py-3.5 transition hover:border-slate-300 hover:shadow-sm">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-slate-800">{{ $item['name'] }}</p>
                            <p class="text-sm font-bold" style="color: var(--zone-primary);">{{ \App\Support\Money::ngn($item['price_ngn']) }}</p>
                        </div>
                        <form method="POST" action="{{ route('storefront.buy') }}">
                            @csrf
                            <input type="hidden" name="canonical_service_id" value="{{ $item['canonical_service_id'] }}">
                            <input type="hidden" name="country" value="{{ $selectedCountry }}">
                            <button type="submit" class="btn-primary shrink-0">Buy</button>
                        </form>
                    </div>
                @endforeach
            </div>
            @if ($total > $shown)
                <p class="mt-4 text-center text-xs text-slate-400">Showing {{ $shown }} of {{ number_format($total) }} services, use the search box to find a specific one.</p>
            @endif
        @endif

        {{-- Live "Recent SMS Orders" panel, same polling contract as before the
             tabs were retired (data-recent-orders-panel + data-poll-url). --}}
        <div class="card mt-8">
            <div class="mb-1 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-slate-900">Recent SMS Orders</h2>
                <span class="flex items-center gap-1.5 text-xs text-emerald-600">
                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                    Live
                </span>
            </div>
            <p class="mb-3 text-xs text-slate-400">If a code is delayed, it appears here automatically, no refresh needed.</p>
            <div data-recent-orders-panel data-poll-url="{{ route('dashboard.recent-orders') }}" class="divide-y divide-slate-100">
                @include('dashboard.partials.recent-orders')
            </div>
        </div>
    </div>
</x-layouts.dashboard>
