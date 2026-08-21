<?php

namespace App\Http\Controllers;

use App\Services\CanonicalCatalog;
use App\Services\PricingCalculator;
use App\Support\CountryNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Public, unauthenticated pricing. Powers the homepage pricing section, the
 * ad landing page's number-pricing widget, and the standalone /pricing page.
 *
 * It reuses the same catalogue read-model and price conversion the storefront
 * uses, so a "from ₦X" quoted here is exactly what a signed-in customer would
 * be charged. It NEVER exposes a provider name, only country + service +
 * Naira price. Results are capped and cached briefly so the endpoint stays
 * cheap and cannot be hammered.
 */
class PricingController extends Controller
{
    public function __construct(
        private readonly CanonicalCatalog $catalog,
        private readonly PricingCalculator $pricing,
    ) {}

    /** Most a public feed will ever return for one country. */
    private const MAX_ITEMS = 48;

    /** Minutes the per-country feed is cached. */
    private const CACHE_MINUTES = 5;

    /** The standalone public pricing page. */
    public function index(Request $request): View
    {
        $countries = $this->countryOptions();

        $selected = CountryNormalizer::canonical((string) $request->query('country', ''));
        if (! $countries->contains($selected)) {
            $selected = (string) ($countries->first() ?? '');
        }

        return view('pricing.index', [
            'countries' => $countries,
            'selectedCountry' => $selected,
        ]);
    }

    /**
     * JSON price feed for one country, consumed by the homepage and landing
     * widgets when the visitor changes the country. Same data as the page.
     */
    public function feed(Request $request): JsonResponse
    {
        $countries = $this->countryOptions();

        $selected = CountryNormalizer::canonical((string) $request->query('country', ''));
        if (! $countries->contains($selected)) {
            $selected = (string) ($countries->first() ?? '');
        }

        return response()->json([
            'country' => $selected,
            'currency' => 'NGN',
            'items' => $selected === ''
                ? []
                : $this->pricesFor($selected)->map(fn (array $row) => [
                    'canonical_service_id' => $row['canonical_service_id'],
                    'name' => $row['name'],
                    'price_ngn' => $row['price_ngn'],
                    'logo' => $row['logo'],
                ])->values(),
        ]);
    }

    /**
     * Cheapest "from" price per service for a country, capped and cached.
     *
     * @return Collection<int, array{name: string, price_ngn: float}>
     */
    private function pricesFor(string $country): Collection
    {
        $key = 'pricing.feed.'.mb_strtolower(trim($country));

        // Cache a plain ARRAY (never a Collection): the database cache store can
        // deserialise a cached object to __PHP_Incomplete_Class in production
        // (see memory [[valusplus-cache-objects]]). Re-wrap after reading.
        $rows = rescue(fn () => Cache::remember($key, now()->addMinutes(self::CACHE_MINUTES), function () use ($country) {
            return $this->catalog->availableForCountry($country)
                ->take(self::MAX_ITEMS)
                ->map(fn (array $row) => [
                    'canonical_service_id' => (int) $row['canonical']->id,
                    'name' => (string) $row['canonical']->name,
                    'price_ngn' => round($this->pricing->convertUsdToNgn($row['offer']->userPrice), 2),
                    // Same brand logo the dashboard storefront shows, over a
                    // letter-avatar fallback. Null when we have no logo.
                    'logo' => \App\Support\ServiceLogo::url((string) $row['canonical']->name),
                ])
                ->values()
                ->all();
        }), [], false);

        return collect(is_array($rows) ? $rows : []);
    }

    /**
     * Distinct active country NAMES, folded across provider naming variants.
     * Mirrors the storefront's list so public prices line up with what a
     * signed-in customer sees.
     *
     * @return Collection<int, string>
     */
    private function countryOptions(): Collection
    {
        return \App\Support\PublicCatalog::countryNames();
    }
}
