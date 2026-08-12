<x-layouts.dashboard title="Buy a Number">
    <div class="mx-auto max-w-5xl">
        <div class="mb-6">
            <h1 class="text-xl font-bold text-slate-900">Buy a Number</h1>
            <p class="text-sm text-slate-500">Pick a country and service, we automatically use the best available option. One price, no guesswork.</p>
        </div>

        {{-- Admin-managed promo banner. Styled like the analytics KPI tile
             (solid pine, top sheen + corner bloom) with a glowing badge. --}}
        @if ($advert)
            <div class="kpi-card fade-in mb-6" style="background-color:#122f29;">
                <div class="relative flex items-start justify-between gap-3">
                    <span class="advert-glow-badge">
                        <x-icon.sparkles class="h-5 w-5 sm:h-6 sm:w-6" />
                    </span>
                </div>
                <h2 class="relative mt-3 text-lg font-extrabold uppercase leading-tight tracking-tight text-white sm:mt-4 sm:text-xl">{{ $advert['heading'] }}</h2>
                <p class="relative mt-2 max-w-xl text-sm leading-relaxed text-white/70 sm:text-[15px]">{{ $advert['body'] }}</p>
                <a href="{{ $advert['button_url'] }}" target="_blank" rel="noopener"
                   class="relative mt-4 inline-flex items-center gap-2 rounded-full bg-white px-4 py-2.5 text-sm font-semibold text-pine shadow-sm transition hover:-translate-y-0.5 hover:bg-white/90 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white active:translate-y-0">
                    <x-icon.whatsapp class="h-4 w-4 text-[#25D366]" />
                    {{ $advert['button_text'] }}
                </a>
            </div>
        @endif

        {{-- Country + service toolbar. GET so the selection is shareable and
             survives a Buy error redirect. --}}
        <form method="GET" action="{{ route('dashboard') }}" class="surface mb-6 flex flex-col gap-3 p-3 sm:flex-row sm:items-center">
            <label class="relative sm:w-56">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400"><x-icon.globe class="h-4 w-4" /></span>
                <select name="country" class="field-select w-full pl-10" onchange="this.form.submit()" data-searchable data-search-placeholder="Search country...">

                    @forelse ($countries as $c)
                        <option value="{{ $c }}" @selected($selectedCountry === $c) @if ($flag = \App\Support\CountryFlag::url(null, $c)) data-flag="{{ $flag }}" @endif>{{ $c }}</option>
                    @empty
                        <option value="">No countries available</option>
                    @endforelse
                </select>
            </label>
            <label class="relative flex-1">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400"><x-icon.search class="h-4 w-4" /></span>
                <input type="text" name="q" value="{{ $search }}" placeholder="Search WhatsApp, Telegram, Google…" class="field-input w-full pl-10">
            </label>
            <button type="submit" class="btn-primary sm:shrink-0">Search</button>
        </form>

        @if ($items->isEmpty())
            <div class="card flex flex-col items-center justify-center py-16 text-center">
                <span class="mb-4 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400"><x-icon.search class="h-5 w-5" /></span>
                <p class="text-sm font-semibold text-slate-700">No services available here yet</p>
                <p class="mt-1 text-xs text-slate-400">Try another country, or check back soon.</p>
            </div>
        @else
            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 sm:gap-3 xl:grid-cols-3">
                @foreach ($items as $item)
                    <div class="surface group flex items-center gap-3 p-3 transition hover:-translate-y-0.5 hover:ring-slate-300 sm:gap-3.5 sm:p-4">
                        <span class="relative flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gold/15 text-xs font-semibold text-gold-deep sm:h-10 sm:w-10 sm:text-sm">
                            {{ strtoupper(substr($item['name'], 0, 1)) }}
                            @if ($logo = \App\Support\ServiceLogo::url($item['name']))
                                <img src="{{ $logo }}" alt="" loading="lazy" onerror="this.remove()"
                                     class="absolute inset-0 h-full w-full rounded-full bg-white object-contain p-1">
                            @endif
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[13px] font-medium text-slate-800">{{ $item['name'] }}</p>
                            <p class="truncate text-xs text-slate-400">from <span class="font-semibold text-pine">{{ \App\Support\Money::ngn($item['price_ngn']) }}</span></p>
                        </div>
                        <form method="POST" action="{{ route('storefront.buy') }}" class="shrink-0">
                            @csrf
                            <input type="hidden" name="canonical_service_id" value="{{ $item['canonical_service_id'] }}">
                            <input type="hidden" name="country" value="{{ $selectedCountry }}">
                            <button type="submit" class="btn-primary shrink-0 px-4 py-1.5 text-[13px]">Buy</button>
                        </form>
                    </div>
                @endforeach
            </div>
            <div class="mt-5 flex flex-col items-center gap-3">
                <p class="text-xs text-slate-400">{{ number_format($total) }} service{{ $total === 1 ? '' : 's' }} in {{ $selectedCountry }}. Tip: use search to jump straight to one.</p>
                {{ $items->links() }}
            </div>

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
