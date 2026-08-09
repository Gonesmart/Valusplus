<?php

namespace App\Services;

use App\DataTransferObjects\CanonicalOffer;
use App\Models\CanonicalService;
use App\Models\ServicePricing;
use Illuminate\Support\Collection;

/**
 * Read-model for the unified storefront: given a canonical service and a
 * country (by ISO code), what active provider offers exist and which is
 * cheapest. This is the foundation the order engine's cheapest-in-stock
 * waterfall (a later increment) consumes; it never touches money or a
 * provider API, it only reads the local catalogue.
 *
 * "Cheapest" means lowest provider COST. The price shown to the customer is
 * that row's precomputed user_price (markup on the cheapest cost), which is
 * exactly the "protect margin" rule: the storefront quotes markup(min cost),
 * and the purchase waterfall only ever falls back to a pricier provider whose
 * cost still clears that quoted price.
 */
class CanonicalCatalog
{
    /**
     * Every active provider offer for this canonical service in this country,
     * cheapest cost first. Only counts rows where BOTH the provider service
     * and the country are active. Empty if nobody currently offers it.
     *
     * @return Collection<int, CanonicalOffer>
     */
    public function offersFor(CanonicalService $canonical, string $iso): Collection
    {
        return ServicePricing::query()
            ->select('service_pricing.*', 'services.provider as provider_key')
            ->join('services', 'services.id', '=', 'service_pricing.service_id')
            ->join('countries', 'countries.id', '=', 'service_pricing.country_id')
            ->where('services.canonical_service_id', $canonical->id)
            ->where('services.is_active', true)
            ->where('countries.is_active', true)
            ->whereRaw('LOWER(countries.iso_code) = ?', [strtolower($iso)])
            // Cost is the sort key (cheapest supplier first); id is a
            // deterministic tiebreak so two equal-cost providers order stably.
            ->orderBy('service_pricing.cost')
            ->orderBy('service_pricing.id')
            ->get()
            ->map(fn (ServicePricing $row) => new CanonicalOffer(
                canonicalServiceId: $canonical->id,
                iso: strtoupper($iso),
                provider: $row->provider_key,
                servicePricingId: $row->id,
                serviceId: (int) $row->service_id,
                countryId: (int) $row->country_id,
                cost: (float) $row->cost,
                userPrice: (float) $row->user_price,
            ));
    }

    /**
     * The single cheapest active offer, or null if none exists. This is what
     * the storefront quotes.
     */
    public function cheapestOffer(CanonicalService $canonical, string $iso): ?CanonicalOffer
    {
        return $this->offersFor($canonical, $iso)->first();
    }
}
