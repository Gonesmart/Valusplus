{{--
    International tabs: country-first. "1. Select Country" is cheap to
    pre-render (bounded by that server's country count, e.g. ~195 for Hero —
    nowhere near the 16k service×country row explosion this replaces).
    "2. Select Service" starts empty/disabled and is populated on demand via
    DashboardController::servicesForCountry() once a country is chosen. The
    result (price + Buy) only appears once both are picked — see app.js's
    [data-country-first-panel] wiring.
--}}
<div data-country-first-panel>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label class="field-label">1. Select Country</label>
            <div data-country-combobox>
                <x-combobox name="country_id" placeholder="Search or select a country">
                    @foreach ($tab['countries'] as $country)
                        <li data-combobox-option data-value="{{ $country->id }}" data-label="{{ strtolower($country->name) }}"
                            class="cursor-pointer px-3 py-2 text-sm hover:bg-slate-50">
                            {{ $country->name }}
                        </li>
                    @endforeach
                </x-combobox>
            </div>
        </div>
        <div>
            <label class="field-label">2. Select Service</label>
            <div data-service-combobox>
                <x-combobox name="service_id" placeholder="Search or select a service" :disabled="true" />
            </div>
        </div>
    </div>

    <div class="mt-4 hidden overflow-hidden rounded-[var(--radius-control)] ring-1 ring-slate-100" data-country-first-result>
        <table class="w-full text-sm">
            <thead class="bg-slate-50">
                <tr class="text-left text-xs uppercase tracking-wide text-slate-500">
                    <th class="px-4 py-3 font-semibold">Service</th>
                    <th class="px-4 py-3 font-semibold">Country</th>
                    <th class="px-4 py-3 font-semibold">Price</th>
                    <th class="px-4 py-3 text-right font-semibold">Action</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-800 text-xs sm:text-sm" data-result-service></td>
                    <td class="px-4 py-3 text-slate-600" data-result-country></td>
                    <td class="px-4 py-3 font-semibold text-slate-700" data-result-price></td>
                    <td class="px-4 py-3 text-right">
                        <form method="POST" action="{{ route('orders.store') }}">
                            @csrf
                            <input type="hidden" name="service_id" data-result-service-id>
                            <input type="hidden" name="country_id" data-result-country-id>
                            <button type="submit" class="btn-primary text-xs sm:text-sm">Buy</button>
                        </form>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <p class="mt-4 text-center text-sm text-slate-400" data-country-first-placeholder>
        Please select a country and service to see availability.
    </p>
</div>
