<?php

namespace App\Support;

/**
 * Turns a raw eSIM destination string into a readable dropdown label + flag.
 *
 * The catalogue stores a plan's coverage in `country_name`, which is either a
 * single country ("BE" or "Belgium") or a raw list of ISO codes for a regional
 * bundle ("NO,DE,BE,FI,...,TR"). The raw list is unreadable and overflows, so a
 * multi-code value becomes a region label like "Europe 35+ areas" (the region
 * is inferred from the codes' shared continent, so it works even when the
 * `region` column is empty). A single country becomes its name + flag.
 */
class EsimDestination
{
    /**
     * @return array{value: string, label: string, flag: ?string}
     */
    public static function describe(string $raw): array
    {
        $raw = trim($raw);
        $tokens = array_values(array_filter(
            array_map('trim', preg_split('/[,\/|]+/', $raw) ?: []),
            fn ($t) => $t !== '',
        ));

        // Regional / multi-country bundle -> "Region N+ areas". The region is the
        // majority continent of the codes (so a transcontinental outlier like TR
        // in an otherwise-European list doesn't force "Global"); a genuine mix
        // stays "Global".
        if (count($tokens) >= 2) {
            $tally = [];
            foreach ($tokens as $t) {
                $c = self::continent($t);
                if ($c !== null) {
                    $tally[$c] = ($tally[$c] ?? 0) + 1;
                }
            }

            $region = 'Global';
            if ($tally !== []) {
                arsort($tally);
                $top = array_key_first($tally);
                // A clear majority of the recognised codes -> name that continent.
                if ($tally[$top] * 2 > array_sum($tally)) {
                    $region = $top;
                }
            }

            return ['value' => $raw, 'label' => $region.' '.count($tokens).'+ areas', 'flag' => null];
        }

        // Single country: prefer a proper name, keep a flag on the left.
        $token = $tokens[0] ?? $raw;
        if (preg_match('/^[A-Za-z]{2}$/', $token)) {
            $iso = strtoupper($token);

            return ['value' => $raw, 'label' => CountryFlag::name($iso) ?? $iso, 'flag' => CountryFlag::url($iso, $iso)];
        }

        return ['value' => $raw, 'label' => CountryNormalizer::canonical($token), 'flag' => CountryFlag::url(null, $token)];
    }

    /** Continent for an ISO alpha-2 code, or null when it isn't a plain code. */
    private static function continent(string $token): ?string
    {
        if (! preg_match('/^[A-Za-z]{2}$/', $token)) {
            return null;
        }

        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (self::CONTINENTS as $name => $codes) {
                foreach ($codes as $c) {
                    $map[$c] = $name;
                }
            }
        }

        return $map[strtoupper($token)] ?? null;
    }

    /** ISO alpha-2 codes grouped by continent (flattened lazily above). */
    private const CONTINENTS = [
        'Europe' => ['AL', 'AD', 'AT', 'BY', 'BE', 'BA', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IS', 'IE', 'IT', 'XK', 'LV', 'LI', 'LT', 'LU', 'MT', 'MD', 'MC', 'ME', 'NL', 'MK', 'NO', 'PL', 'PT', 'RO', 'RU', 'SM', 'RS', 'SK', 'SI', 'ES', 'SE', 'CH', 'UA', 'GB', 'VA', 'GI', 'FO', 'IM', 'JE', 'GG', 'AX'],
        'Asia' => ['AF', 'AM', 'AZ', 'BH', 'BD', 'BT', 'BN', 'KH', 'CN', 'GE', 'HK', 'IN', 'ID', 'IR', 'IQ', 'IL', 'JP', 'JO', 'KZ', 'KW', 'KG', 'LA', 'LB', 'MO', 'MY', 'MV', 'MN', 'MM', 'NP', 'KP', 'OM', 'PK', 'PS', 'PH', 'QA', 'SA', 'SG', 'KR', 'LK', 'SY', 'TW', 'TJ', 'TH', 'TL', 'TR', 'TM', 'AE', 'UZ', 'VN', 'YE'],
        'Africa' => ['DZ', 'AO', 'BJ', 'BW', 'BF', 'BI', 'CV', 'CM', 'CF', 'TD', 'KM', 'CG', 'CD', 'CI', 'DJ', 'EG', 'GQ', 'ER', 'SZ', 'ET', 'GA', 'GM', 'GH', 'GN', 'GW', 'KE', 'LS', 'LR', 'LY', 'MG', 'MW', 'ML', 'MR', 'MU', 'MA', 'MZ', 'NA', 'NE', 'NG', 'RW', 'ST', 'SN', 'SC', 'SL', 'SO', 'ZA', 'SS', 'SD', 'TZ', 'TG', 'TN', 'UG', 'EH', 'ZM', 'ZW', 'RE', 'YT'],
        'North America' => ['AG', 'BS', 'BB', 'BZ', 'BM', 'CA', 'KY', 'CR', 'CU', 'DM', 'DO', 'SV', 'GL', 'GD', 'GP', 'GT', 'HT', 'HN', 'JM', 'MQ', 'MX', 'MS', 'NI', 'PA', 'PR', 'BL', 'KN', 'LC', 'MF', 'PM', 'VC', 'SX', 'TT', 'TC', 'US', 'VG', 'VI', 'AI', 'AW', 'BQ', 'CW'],
        'South America' => ['AR', 'BO', 'BR', 'CL', 'CO', 'EC', 'FK', 'GF', 'GY', 'PY', 'PE', 'SR', 'UY', 'VE'],
        'Oceania' => ['AS', 'AU', 'CK', 'FJ', 'PF', 'GU', 'KI', 'MH', 'FM', 'NR', 'NC', 'NZ', 'NU', 'MP', 'PW', 'PG', 'WS', 'SB', 'TK', 'TO', 'TV', 'VU', 'WF', 'CX', 'CC'],
    ];
}
