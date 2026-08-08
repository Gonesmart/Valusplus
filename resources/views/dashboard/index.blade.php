<x-layouts.dashboard title="Buy a Number">
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            {{-- Wallet balance card (the one dark pine surface) --}}
            <div class="card mb-6" style="background-color: var(--zone-accent);">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] uppercase tracking-wider text-white/55">NGN Wallet · Available balance</span>
                    <span class="rounded-full bg-gold/20 px-2 py-0.5 text-[11px] font-semibold text-gold">Active</span>
                </div>
                <p class="mt-3 font-mono text-4xl font-extrabold tabular-nums text-white">{{ \App\Support\Money::ngnFromUsd((float) auth()->user()->balance) }}</p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <a href="{{ route('wallet.index') }}" class="btn-primary rounded-full px-4">
                        <x-icon.plus />
                        Add funds
                    </a>
                    <a href="{{ route('transactions.index') }}" class="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/10 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-white/15">
                        Transaction history
                    </a>
                </div>
            </div>

            <!-- Storefront -->
            <div class="card">
                {{-- One flat tab strip, USA 1 / USA 2 / Intl S1 / Intl S2, each a
                     direct, one-click server pick (no nested sub-toggle). --}}
                <div class="flex flex-wrap items-center gap-2" role="tablist">
                    @foreach ($tabs as $tab)
                        <button type="button" class="tab-button text-xs sm:text-sm {{ $activeTab === $tab['key'] ? 'is-active' : '' }}"
                                data-tab-button="{{ $tab['key'] }}" data-tab-international="{{ $tab['isInternational'] ? '1' : '' }}">
                            {{ $tab['label'] }}
                        </button>
                    @endforeach
                </div>

                <!-- Refund reassurance banner -->
                <div class="refund-banner mt-4">
                    <x-icon.shield-check class="h-5 w-5 shrink-0" />
                    <span>Buy a phone number for 10 to 20 minutes. Your money is automatically refunded if you don't receive an SMS.</span>
                </div>

                {{-- Search only applies to the flat US-style lists, International
                     tabs search inside each dropdown instead (hidden/shown by the
                     tab-switch handler in app.js). --}}
                <div class="mt-4 flex flex-wrap gap-2 {{ ($tabs->firstWhere('key', $activeTab))['isInternational'] ? 'hidden' : '' }}" data-flat-search-bar>
                    <div class="relative min-w-0 flex-1">
                        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
                            <x-icon.search class="h-4 w-4" />
                        </span>
                        <input type="search" data-service-search placeholder="Search for a service…" class="field-input pl-9">
                    </div>
                </div>

                @foreach ($tabs as $tab)
                    <div data-tab-panel="{{ $tab['key'] }}" class="mt-4 {{ $activeTab === $tab['key'] ? '' : 'hidden' }}">
                        @if ($tab['isInternational'])
                            @include('dashboard.partials.country-first-panel', ['tab' => $tab])
                        @else
                            <div class="max-h-[22rem] overflow-y-auto overflow-x-auto rounded-[var(--radius-control)] ring-1 ring-slate-100">
                                <table class="w-full text-sm">
                                    <thead class="sticky top-0 bg-slate-50">
                                        <tr class="text-left text-xs uppercase tracking-wide text-slate-500">
                                            <th class="px-4 py-3 font-semibold">Service</th>
                                            <th class="px-4 py-3 font-semibold">Price</th>
                                            <th class="px-4 py-3 text-right font-semibold">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @forelse ($tab['offerings'] as $offering)
                                            @include('dashboard.partials.service-row', ['offering' => $offering, 'showCountry' => false])
                                        @empty
                                            <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">No services available on this server yet.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endforeach

                <p data-no-results class="hidden py-6 text-center text-sm text-slate-400">No services match your search.</p>
            </div>
        </div>

        <!-- Recent SMS Orders (live) -->
        <div class="lg:col-span-1">
            <div class="card">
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
    </div>
</x-layouts.dashboard>
