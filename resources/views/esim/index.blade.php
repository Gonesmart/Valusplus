<x-layouts.dashboard title="Buy eSIM">
    <div class="mb-6 flex items-center gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
            <x-icon.globe class="h-5 w-5" />
        </span>
        <div class="min-w-0">
            <h1 class="text-lg font-semibold text-slate-900 sm:text-xl">Buy an eSIM</h1>
            <p class="text-xs text-slate-500 sm:text-sm">Instant data plans for travel. Install by QR, no physical SIM.</p>
        </div>
    </div>

    <form method="GET" class="card mb-6 flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="min-w-0 flex-1">
            <label for="destination" class="field-label">Destination</label>
            <select id="destination" name="destination" class="field-input" onchange="this.form.submit()" data-searchable data-search-placeholder="Search destination...">
                <option value="">All destinations</option>
                @foreach ($destinations as $destination)
                    <option value="{{ $destination }}" @selected($selected === $destination)>{{ $destination }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-0 sm:w-40">
            <label for="duration" class="field-label">Duration</label>
            <select id="duration" name="duration" class="field-input" onchange="this.form.submit()">
                <option value="">Any duration</option>
                @foreach ($durations as $d)
                    <option value="{{ $d }}" @selected((string) $duration === (string) $d)>{{ $d }} {{ $d === 1 ? 'day' : 'days' }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-0 flex-1">
            <label for="q" class="field-label">Search</label>
            <input id="q" name="q" type="text" value="{{ $search }}" placeholder="Country or plan name..." class="field-input">
        </div>
        <button type="submit" class="btn-primary shrink-0">Search</button>
    </form>

    @if ($plans->isEmpty())
        <x-empty-state title="No eSIM plans found">
            <x-slot:icon><x-icon.globe class="h-6 w-6" /></x-slot:icon>
            Try a different destination, or check back soon.
        </x-empty-state>
    @else
        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3">
            @foreach ($plans as $plan)
                <a href="{{ route('esim.show', $plan) }}"
                   class="card group flex flex-col gap-2.5 p-3.5 transition hover:-translate-y-0.5 hover:shadow-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pine sm:gap-3 sm:p-5">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="relative flex h-9 w-9 shrink-0 items-center justify-center overflow-hidden rounded-full bg-pine/10 text-pine">
                                <x-icon.globe class="h-4 w-4" />
                                @if ($flag = \App\Support\CountryFlag::url($plan->country_code, $plan->country_name))
                                    <img src="{{ $flag }}" alt="" loading="lazy" onerror="this.remove()"
                                         class="absolute inset-0 h-full w-full rounded-full object-cover">
                                @endif
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-slate-900">{{ $plan->country_name ? \App\Support\CountryNormalizer::canonical($plan->country_name, $plan->country_code) : ($plan->region ?? $plan->name) }}</p>
                                <p class="truncate text-xs text-slate-400">{{ $plan->name }}</p>
                            </div>
                        </div>
                        <span class="shrink-0 rounded-full bg-pine/10 px-2 py-0.5 text-[11px] font-medium text-pine">{{ $plan->durationLabel() }}</span>
                    </div>
                    <div class="flex items-end justify-between gap-1">
                        <span class="text-base font-semibold text-slate-900 sm:text-lg">{{ $plan->dataLabel() }}</span>
                        <span class="text-sm font-semibold text-pine sm:text-base">{{ \App\Support\Money::ngnFromUsd((float) $plan->customer_price) }}</span>
                    </div>
                    {{-- A clear call-to-action so the card is obviously tappable. The
                         whole card is the link; this is the visible affordance. --}}
                    <span class="mt-0.5 inline-flex items-center justify-center gap-1.5 rounded-[var(--radius-control)] bg-black px-3 py-2 text-[13px] font-medium text-white transition group-hover:bg-pine group-hover:-translate-y-0.5 group-hover:shadow-md group-active:translate-y-0 group-active:scale-[0.98] sm:text-sm sm:font-semibold">
                        View plan
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="h-4 w-4">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                        </svg>
                    </span>
                </a>
            @endforeach
        </div>
    @endif
</x-layouts.dashboard>
