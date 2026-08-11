<?php

namespace App\Support;

/**
 * Normalises country naming across providers so the SAME country is never split
 * into two storefront entries because two upstreams named it differently
 * ("US" / "USA" / "United States"). Driven primarily by the ISO code when we
 * have one (the reliable signal the user asked for), falling back to a small
 * alias table on the name.
 *
 * Extend CANON to fold more variants; keep aliases tight to avoid false merges.
 */
class CountryNormalizer
{
    /** Canonical display name => the lower-cased NAME variants that fold into it. */
    private const CANON = [
        'United States' => ['us', 'usa', 'u.s.', 'u.s.a.', 'united states', 'united states of america'],
        'United Kingdom' => ['uk', 'gb', 'u.k.', 'united kingdom', 'great britain', 'united kingdom of great britain and northern ireland'],
    ];

    /** ISO (or common) codes => canonical display name. */
    private const CODE_CANON = [
        'US' => 'United States', 'USA' => 'United States',
        'GB' => 'United Kingdom', 'UK' => 'United Kingdom',
    ];

    /** ISO codes that belong to each canonical name (for code-based matching). */
    private const CANON_CODES = [
        'United States' => ['US', 'USA'],
        'United Kingdom' => ['GB', 'UK'],
    ];

    /**
     * Canonical display name for a country. Prefers the ISO code when given.
     * Returns the trimmed original when nothing matches.
     */
    public static function canonical(?string $name, ?string $code = null): string
    {
        $code = strtoupper(trim((string) $code));
        if ($code !== '' && isset(self::CODE_CANON[$code])) {
            return self::CODE_CANON[$code];
        }

        $key = mb_strtolower(trim((string) $name));
        foreach (self::CANON as $canonical => $variants) {
            if (in_array($key, $variants, true)) {
                return $canonical;
            }
        }

        return trim((string) $name);
    }

    /**
     * Lower-cased NAME variants that all normalise to the same canonical as
     * $name, for matching a raw `countries.name` column. A country with no known
     * variants returns just its own lower-cased name.
     *
     * @return array<int, string>
     */
    public static function aliases(string $name): array
    {
        $canonical = self::canonical($name);

        return self::CANON[$canonical] ?? [mb_strtolower(trim($name))];
    }

    /**
     * ISO codes for the canonical of $name (empty when it isn't a folded
     * country), for matching a raw `country_code` column.
     *
     * @return array<int, string>
     */
    public static function codes(string $name): array
    {
        return self::CANON_CODES[self::canonical($name)] ?? [];
    }
}
