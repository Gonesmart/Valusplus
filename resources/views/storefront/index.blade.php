<x-layouts.dashboard title="Buy a Number">
    <div class="mx-auto max-w-5xl">
        {{-- Auto-rotating promo carousel, sits ABOVE the page title. Advances
             every 2s (app.js), pauses on hover, dots added by app.js. Slide 1's
             copy + link stay admin-editable via the Advert settings. --}}
        @php
            $advertOn = \App\Support\Advert::enabled();
            $promo = \App\Support\Advert::data();
            $marketplaceOn = (bool) config('marketplace.feature_enabled');
        @endphp
        <div class="mb-6" data-carousel data-carousel-interval="2000">
            <div class="relative overflow-hidden rounded-[var(--radius-card)] shadow-sm">
                <div class="flex touch-pan-y select-none" data-carousel-track>

                    {{-- 1 · Start your own reselling business (emerald) — admin-toggled --}}
                    @if ($advertOn)
                        <div class="promo-slide" style="background-color:#0b3b31; background-image:linear-gradient(135deg,#0b3b31 0%,#17604f 100%);">
                            <span class="promo-badge"><x-icon.sparkles class="h-5 w-5 sm:h-6 sm:w-6" /></span>
                            <h2 class="mt-3 text-base font-extrabold uppercase leading-tight tracking-tight sm:mt-4 sm:text-xl">{{ $promo['heading'] }}</h2>
                            <p class="mt-1.5 max-w-xl text-xs leading-relaxed text-white/70 sm:mt-2 sm:text-sm">{{ $promo['body'] }}</p>
                            <a href="{{ $promo['button_url'] }}" target="_blank" rel="noopener" class="promo-btn">
                                <x-icon.whatsapp class="h-4 w-4 text-[#25D366]" /> {{ $promo['button_text'] }}
                            </a>
                        </div>
                    @endif

                    {{-- 2 · Digital marketplace (violet) --}}
                    <div class="promo-slide" style="background-color:#5b21b6; background-image:linear-gradient(135deg,#5b21b6 0%,#7c3aed 100%);">
                        <span class="promo-badge"><x-icon.grid class="h-5 w-5 sm:h-6 sm:w-6" /></span>
                        <h2 class="mt-3 text-base font-extrabold uppercase leading-tight tracking-tight sm:mt-4 sm:text-xl">Shop the digital marketplace</h2>
                        <p class="mt-1.5 max-w-xl text-xs leading-relaxed text-white/70 sm:mt-2 sm:text-sm">Vetted accounts, subscriptions and digital goods, delivered instantly to your wallet.</p>
                        @if ($marketplaceOn)
                            <a href="{{ route('marketplace.index') }}" class="promo-btn">
                                <x-icon.grid class="h-4 w-4" /> Visit Marketplace
                            </a>
                        @else
                            <span class="promo-soon">Coming soon</span>
                        @endif
                    </div>

                    {{-- 3 · Travel eSIM (ocean blue) — coming soon --}}
                    <div class="promo-slide" style="background-color:#075985; background-image:linear-gradient(135deg,#075985 0%,#0e7490 100%);">
                        <span class="promo-badge"><x-icon.globe class="h-5 w-5 sm:h-6 sm:w-6" /></span>
                        <h2 class="mt-3 text-base font-extrabold uppercase leading-tight tracking-tight sm:mt-4 sm:text-xl">Travel eSIMs, data anywhere</h2>
                        <p class="mt-1.5 max-w-xl text-xs leading-relaxed text-white/70 sm:mt-2 sm:text-sm">Stay connected in 190+ countries. No physical SIM, instant activation.</p>
                        <span class="promo-soon">Coming soon</span>
                    </div>

                    {{-- 4 · Verification numbers (amber) --}}
                    <div class="promo-slide" style="background-color:#9a3412; background-image:linear-gradient(135deg,#9a3412 0%,#c2410c 100%);">
                        <span class="promo-badge"><x-icon.device-phone class="h-5 w-5 sm:h-6 sm:w-6" /></span>
                        <h2 class="mt-3 text-base font-extrabold uppercase leading-tight tracking-tight sm:mt-4 sm:text-xl">Get any country number</h2>
                        <p class="mt-1.5 max-w-xl text-xs leading-relaxed text-white/70 sm:mt-2 sm:text-sm">Verify any app with a temporary number. Automatic refund if no code arrives.</p>
                        <a href="#buy-search" class="promo-btn">
                            <x-icon.search class="h-4 w-4" /> Browse numbers
                        </a>
                    </div>

                </div>

                {{-- Manual controls (arrows on sm+, swipe on mobile) --}}
                <button type="button" data-carousel-prev aria-label="Previous slide" class="promo-arrow left-2">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M15 18l-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <button type="button" data-carousel-next aria-label="Next slide" class="promo-arrow right-2">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            </div>
            <div class="mt-3 flex justify-center gap-2" data-carousel-dots></div>
        </div>

        <div class="mb-6">
            <h1 class="text-xl font-bold text-slate-900">Buy a Number</h1>
            <p class="text-sm text-slate-500">Pick a country and service, we automatically use the best available option. One price, no guesswork.</p>
        </div>

        {{-- Country + service toolbar. GET so the selection is shareable and
             survives a Buy error redirect. --}}
        <form method="GET" action="{{ route('dashboard') }}" id="buy-search" class="surface mb-6 flex scroll-mt-24 flex-col gap-3 p-3 sm:flex-row sm:items-center">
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
