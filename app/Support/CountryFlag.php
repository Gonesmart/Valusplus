<?php

namespace App\Support;

/**
 * Best-effort country flag image for an eSIM plan. Derives an ISO 3166-1 alpha-2
 * code from the plan's country_code (or name) and returns a flag URL. The caller
 * renders it over a globe-icon fallback: an unknown/regional code yields no flag
 * and the globe shows instead.
 */
class CountryFlag
{
    /** Two-letter ISO code for flagcdn, or null when there isn't a clean one. */
    public static function iso2(?string $code, ?string $name = null): ?string
    {
        $code = strtoupper(trim((string) $code));

        // "ES-XCI" (Canary Islands) -> "ES"; "US" stays "US".
        $head = explode('-', $code)[0];
        if (preg_match('/^[A-Z]{2}$/', $head)) {
            return $head === 'UK' ? 'GB' : $head;
        }

        // No usable code: fall back to a folded country's ISO (US / UK -> GB).
        if ($name !== null) {
            foreach (CountryNormalizer::codes($name) as $c) {
                if (preg_match('/^[A-Z]{2}$/', $c)) {
                    return $c === 'UK' ? 'GB' : $c;
                }
            }
        }

        return null;
    }

    /** A flag image URL, or null when no sensible ISO code exists. */
    public static function url(?string $code, ?string $name = null): ?string
    {
        $iso = self::iso2($code, $name);

        return $iso ? 'https://flagcdn.com/w40/'.strtolower($iso).'.png' : null;
    }
}
