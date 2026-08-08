<?php

namespace App\Http\Controllers;

use App\Models\Country;
use App\Models\ServicePricing;
use App\Models\User;
use App\Services\PricingCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly PricingCalculator $pricing) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $favoritedServiceIds = $user->favorites()->pluck('service_id')->all();
        $tabs = $this->buildTabs($favoritedServiceIds);
        $activeTab = $tabs->firstWhere('key', $request->query('tab')) ? $request->query('tab') : $tabs->first()['key'];

        return view('dashboard.index', [
            // One flat 4-tab strip (USA 1/USA 2/Intl S1/Intl S2) — config('providers.
            // servers') is the single source of truth for tab -> real provider
            // routing, and config('providers.panel_labels') for the label text
            // (never hardcoded here; see CLAUDE.md's provider masking rule).
            'tabs' => $tabs,
            'activeTab' => $activeTab,
            'recentOrders' => $user->orders()->with(['service', 'country'])->latest()->limit(6)->get(),
        ]);
    }

    /**
     * One tab per masked server — USA 1/USA 2 (single-country, flat list) and
     * Intl S1/Intl S2 (many countries — country-first: only a cheap, pre-rendered
     * country list here; the service list for a chosen country is fetched on
     * demand via servicesForCountry() below, never pre-rendered).
     *
     * @param  array<int, int>  $favoritedServiceIds
     * @return Collection<int, array<string, mixed>>
     */
    private function buildTabs(array $favoritedServiceIds): Collection
    {
        return collect(config('providers.servers'))
            ->flatMap(fn (array $servers, string $group) => collect($servers)
                ->map(function (string $provider, int $number) use ($group, $favoritedServiceIds) {
                    $isIntl = $group === 'international';

                    $key = ($isIntl ? 'intl' : 'us').$number;

                    return [
                        'key' => $key,
                        'label' => config("providers.panel_labels.{$key}.tab"),
                        'isInternational' => $isIntl,
                        'offerings' => $isIntl ? null : $this->offeringsFor($provider, $favoritedServiceIds),
                        'countries' => $isIntl
                            ? Country::query()->where('provider', $provider)->where('is_active', true)->orderBy('name')->get()
                            : null,
                    ];
                }))
            ->values();
    }

    /**
     * Polled by the dashboard's "Recent SMS Orders" panel to keep it live
     * without a full page reload.
     */
    public function recentOrders(Request $request): View
    {
        $orders = $request->user()->orders()->with(['service', 'country'])->latest()->limit(6)->get();

        return view('dashboard.partials.recent-orders', ['recentOrders' => $orders]);
    }

    /**
     * Country-first step 2 — fetched on demand once a country is picked, never
     * pre-rendered. Scoped to exactly one country, so this is bounded by however
     * many services that one country offers, regardless of total catalog size.
     *
     * $country->provider is used only to scope the query — never rendered into
     * the response (masking rule: no raw provider string reaches customer-facing
     * HTML). An inactive country 404s exactly like a nonexistent one — no signal
     * to distinguish "doesn't exist" from "not curated yet".
     */
    public function servicesForCountry(Country $country): View
    {
        abort_if(! $country->is_active, 404);

        $offerings = ServicePricing::query()
            ->where('country_id', $country->id)
            ->whereHas('service', fn ($q) => $q->where('provider', $country->provider)->where('is_active', true))
            ->with('service')
            ->get()
            ->map(fn (ServicePricing $pricing) => [
                'service_id' => $pricing->service_id,
                'country_id' => $country->id,
                'service_name' => $pricing->service->name,
                'price_ngn' => $this->pricing->convertUsdToNgn((float) $pricing->user_price),
            ])
            ->sortBy('service_name')
            ->values();

        return view('dashboard.partials.service-options', ['offerings' => $offerings]);
    }

    /**
     * @param  array<int, int>  $favoritedServiceIds
     * @return Collection<int, array<string, mixed>>
     */
    private function offeringsFor(string $provider, array $favoritedServiceIds): Collection
    {
        return ServicePricing::query()
            ->whereHas('service', fn ($q) => $q->where('provider', $provider)->where('is_active', true))
            ->whereHas('country', fn ($q) => $q->where('provider', $provider)->where('is_active', true))
            ->with(['service', 'country'])
            ->get()
            ->map(fn (ServicePricing $pricing) => [
                'service_id' => $pricing->service_id,
                'country_id' => $pricing->country_id,
                'service_name' => $pricing->service->name,
                'country_name' => $pricing->country->name,
                'country_iso' => $pricing->country->iso_code,
                'price_ngn' => $this->pricing->convertUsdToNgn((float) $pricing->user_price),
                'is_favorited' => in_array($pricing->service_id, $favoritedServiceIds, true),
            ])
            ->sortBy([['is_favorited', 'desc'], ['service_name', 'asc']])
            ->values();
    }
}
