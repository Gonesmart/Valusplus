<?php

namespace App\Services;

use App\DataTransferObjects\CanonicalOffer;
use App\Models\CanonicalService;
use App\Models\ServicePricing;
use Illuminate\Support\Collection;

/**
 * Read-model for the unified storefront: given a canonical service and a
 * country (by name), what active provider offers exist and which is cheapest.
 * This is the foundation the order engine's cheapest-in-stock waterfall
 * consumes; it never touches money or a provider API, it only reads the local
 * catalogue.
 *
 * Countries are keyed by NAME, not ISO: the synced catalogue leaves iso_code
 * empty, but every provider names the same country identically ("Afghanistan"
 * is "Afghanistan" everywhere), so the trimmed, lower-cased name is the stable
 * cross-provider key. Matching is case/'whitespace-insensitive.
 *
 * "Cheapest" means lowest provider COST. The price shown to the customer is
 * that row's precomputed user_price (markup on the cheapest cost), which is
 * exactly the "protect margin" rule: the storefront quotes markup(min cost),
 * and the purchase waterfall only ever falls back to a pricier provider whose
 * cost still clears that quoted price.
 */
class CanonicalCatalog
{
    public function __construct(private readonly ProviderPerformance $performance) {}

    /**
     * Every active provider offer for this canonical service in this country
     * (by name). Only counts rows where BOTH the provider service and the
     * country are active. Empty if nobody currently offers it.
     *
     * Ordered PREFERRED-cheapest first, then BACKUP providers last (see
     * ProviderPerformance::orderOffers): a backup provider (Hero for the US, or
     * one deprioritised for poor recent delivery) is only reached after every
     * preferred provider, regardless of price. cheapestOffer() and the buy
     * waterfall both read this, so the quoted price equals the charged price.
     *
     * @return Collection<int, CanonicalOffer>
     */
    public function offersFor(CanonicalService $canonical, string $country): Collection
    {
        $offers = ServicePricing::query()
            ->select('service_pricing.*', 'services.provider as provider_key', 'countries.name as country_name')
            ->join('services', 'services.id', '=', 'service_pricing.service_id')
            ->join('countries', 'countries.id', '=', 'service_pricing.country_id')
            ->where('services.canonical_service_id', $canonical->id)
            ->where('services.is_active', true)
            ->where('countries.is_active', true)
            ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(countries.name))'), \App\Support\CountryNormalizer::aliases($country))
            ->orderBy('service_pricing.cost')
            ->orderBy('service_pricing.id')
            ->get()
            ->map(fn (ServicePricing $row) => $this->makeOffer($row, $canonical->id))
            // Unavailable providers are removed entirely, they can never be
            // quoted or routed to for a new rental. Admin-paused, OR flagged out
            // of funds (rejected a rent with NO_MONEY), so a funded provider
            // sets the quote and fulfils instead of a broke one poisoning it.
            ->reject(fn (CanonicalOffer $o): bool => self::isUnavailable($o->provider))
            ->values();

        return $this->performance->orderOffers($offers, $country);
    }

    /**
     * The single cheapest active offer, or null if none exists. This is what
     * the storefront quotes.
     */
    public function cheapestOffer(CanonicalService $canonical, string $country): ?CanonicalOffer
    {
        return $this->offersFor($canonical, $country)->first();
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
    public function availableForCountry(string $country, ?string $search = null): Collection
    {
        $rows = ServicePricing::query()
            ->select('service_pricing.*', 'services.canonical_service_id as cs_id', 'services.provider as provider_key', 'countries.name as country_name')
            ->join('services', 'services.id', '=', 'service_pricing.service_id')
            ->join('countries', 'countries.id', '=', 'service_pricing.country_id')
            ->whereNotNull('services.canonical_service_id')
            ->where('services.is_active', true)
            ->where('countries.is_active', true)
            ->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(TRIM(countries.name))'), \App\Support\CountryNormalizer::aliases($country))
            ->orderBy('service_pricing.cost')
            ->orderBy('service_pricing.id')
            ->get();

        // Per canonical, pick the PREFERRED-cheapest offer (backup providers
        // last, regardless of price), the same ordering the buy waterfall uses,
        // so the "from ₦X" shown here is exactly what a buy would charge.
        $cheapestByCanonical = $rows->groupBy('cs_id')->map(function (Collection $group) use ($country) {
            $offers = $group->map(fn (ServicePricing $row) => $this->makeOffer($row, (int) $row->cs_id))
                ->reject(fn (CanonicalOffer $o): bool => self::isUnavailable($o->provider))
                ->values();

            return $this->performance->orderOffers($offers, $country)->first();
        })->filter(); // drop services whose only provider(s) are paused

        $canonicals = CanonicalService::query()
            ->whereIn('id', $cheapestByCanonical->keys()->all())
            ->when($search !== null && trim($search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($search).'%'))
            ->orderBy('name')
            ->get();

        return $canonicals->map(fn (CanonicalService $canonical) => [
            'canonical' => $canonical,
            'offer' => $cheapestByCanonical->get($canonical->id),
        ])->values();
    }

    /**
     * A provider that can't take a new rental right now: admin-paused, or
     * flagged out of funds. Excluding it from the offer set is what lets the
     * waterfall "reroute" to a funded provider, the funded one becomes the
     * cheapest quote and fulfils at its own margin (no loss), instead of a broke
     * cheapest provider setting the price and then failing every attempt.
     */
    private static function isUnavailable(string $provider): bool
    {
        return \App\Support\ProviderPause::isPaused($provider)
            || \App\Support\ProviderBalanceAlert::isEmpty($provider);
    }

    private function makeOffer(ServicePricing $row, int $canonicalServiceId): CanonicalOffer
    {
        return new CanonicalOffer(
            canonicalServiceId: $canonicalServiceId,
            country: (string) $row->country_name,
            provider: $row->provider_key,
            servicePricingId: $row->id,
            serviceId: (int) $row->service_id,
            countryId: (int) $row->country_id,
            cost: (float) $row->cost,
            userPrice: (float) $row->user_price,
        );
    }
}
