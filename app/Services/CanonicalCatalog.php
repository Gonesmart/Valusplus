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
            ->map(fn (ServicePricing $row) => $this->makeOffer($row, $canonical->id, $iso));
    }

    /**
     * The single cheapest active offer, or null if none exists. This is what
     * the storefront quotes.
     */
    public function cheapestOffer(CanonicalService $canonical, string $iso): ?CanonicalOffer
    {
        return $this->offersFor($canonical, $iso)->first();
    }

    /**
     * Every canonical service with at least one active provider offer in the
     * given country, each paired with its cheapest offer, this is the unified
     * storefront's product list for a country. Bounded by the ACTIVE
     * (admin-curated) catalogue, so grouping the cost-ordered rows in PHP is
     * cheap. Optional case-insensitive search on the canonical name.
     *
     * @return Collection<int, array{canonical: CanonicalService, offer: CanonicalOffer}>
     */
    public function availableForCountry(string $iso, ?string $search = null): Collection
    {
        $rows = ServicePricing::query()
            ->select('service_pricing.*', 'services.canonical_service_id as cs_id', 'services.provider as provider_key')
            ->join('services', 'services.id', '=', 'service_pricing.service_id')
            ->join('countries', 'countries.id', '=', 'service_pricing.country_id')
            ->whereNotNull('services.canonical_service_id')
            ->where('services.is_active', true)
            ->where('countries.is_active', true)
            ->whereRaw('LOWER(countries.iso_code) = ?', [strtolower($iso)])
            ->orderBy('service_pricing.cost')
            ->orderBy('service_pricing.id')
            ->get();

        // Rows are cost-ordered, so the first row per canonical is its cheapest.
        $cheapestByCanonical = $rows->groupBy('cs_id')->map->first();

        $canonicals = CanonicalService::query()
            ->whereIn('id', $cheapestByCanonical->keys()->all())
            ->when($search !== null && trim($search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($search).'%'))
            ->orderBy('name')
            ->get();

        return $canonicals->map(fn (CanonicalService $canonical) => [
            'canonical' => $canonical,
            'offer' => $this->makeOffer($cheapestByCanonical->get($canonical->id), $canonical->id, $iso),
        ])->values();
    }

    private function makeOffer(ServicePricing $row, int $canonicalServiceId, string $iso): CanonicalOffer
    {
        return new CanonicalOffer(
            canonicalServiceId: $canonicalServiceId,
            iso: strtoupper($iso),
            provider: $row->provider_key,
            servicePricingId: $row->id,
            serviceId: (int) $row->service_id,
            countryId: (int) $row->country_id,
            cost: (float) $row->cost,
            userPrice: (float) $row->user_price,
        );
    }
}
