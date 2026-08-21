<?php

namespace App\Support;

use App\Models\Country;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Small read helpers shared by the public marketing surfaces (homepage,
 * landing page, /pricing). Kept separate from the storefront so nothing here
 * ever needs an authenticated user, and cached briefly because these lists
 * change slowly and the pages are unauthenticated.
 */
class PublicCatalog
{
    /** Minutes the public country list is cached. */
    private const CACHE_MINUTES = 10;

    /**
     * Distinct active country NAMES, folded across provider naming variants
     * (US / USA / United States collapse to one), alphabetical. Purely-numeric
     * names are provider artefacts for unnamed countries and are dropped. This
     * matches the storefront's country list so public prices line up with what
     * a signed-in customer sees.
     *
     * @return Collection<int, string>
     */
    public static function countryNames(): Collection
    {
        // Cache a plain ARRAY of strings, never a Collection: the database
        // cache store serialises the value, and reading an object back can
        // deserialise to __PHP_Incomplete_Class in production (see memory
        // [[valusplus-cache-objects]]). We re-wrap in collect() after reading.
        //
        // A public marketing page must never hard-fail on a catalogue read, so
        // a DB hiccup (or an un-migrated environment) degrades to an empty list
        // and the pricing widget simply shows nothing, rather than a 500.
        $names = rescue(fn () => Cache::remember('public.catalog.countries', now()->addMinutes(self::CACHE_MINUTES), function () {
            return Country::query()
                ->where('is_active', true)
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->orderBy('name')
                ->pluck('name')
                ->reject(fn (string $name) => is_numeric(trim($name)))
                ->map(fn (string $name) => CountryNormalizer::canonical($name))
                ->unique(fn (string $name) => mb_strtolower(trim($name)))
                ->sort(SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
                ->all();
        }), [], false);

        return collect(is_array($names) ? $names : []);
    }
}
