{{--
    Country-first step 2 — fetched on demand by DashboardController::
    servicesForCountry() when a country is picked. Rendered as bare <li> items
    injected straight into the (already on-page, initially disabled) service
    combobox's option list — see resources/js/app.js's country-first wiring.
    Price is pre-formatted server-side (data-price-display) so the client never
    reformats currency itself.
--}}
@forelse ($offerings as $offering)
    <li data-combobox-option
        data-value="{{ $offering['service_id'] }}"
        data-label="{{ strtolower($offering['service_name']) }}"
        data-country-id="{{ $offering['country_id'] }}"
        data-price-display="{{ \App\Support\Money::ngn($offering['price_ngn']) }}"
        class="cursor-pointer px-3 py-2 text-sm hover:bg-slate-50">
        {{ $offering['service_name'] }}
    </li>
@empty
    <li class="px-3 py-2 text-sm text-slate-400">No services available for this country yet.</li>
@endforelse
