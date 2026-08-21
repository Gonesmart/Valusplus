<?php

namespace App\Support;

/**
 * Best-effort country flag image. Derives an ISO 3166-1 alpha-2 code from a
 * country code and/or a country NAME and returns a flagcdn URL. The catalogue
 * often has no iso_code (many providers only give a name), so the name map
 * below is the primary path: every storefront country resolves by name.
 *
 * The caller renders the flag over a fallback (globe icon or letter): an
 * unknown/regional name yields no flag and the fallback shows instead.
 */
class CountryFlag
{
    /** Two-letter ISO code for flagcdn, or null when there isn't a clean one. */
    public static function iso2(?string $code, ?string $name = null): ?string
    {
        $code = strtoupper(trim((string) $code));

        // A clean 2-letter code wins: "ES-XCI" (Canary Islands) -> "ES", "US" stays.
        // Guard against a 2-letter word that is really a name ("of", "el") by only
        // trusting it when no fuller name is supplied or the code isn't a stopword.
        $head = explode('-', $code)[0];
        if (preg_match('/^[A-Z]{2}$/', $head)) {
            return $head === 'UK' ? 'GB' : $head;
        }

        // Otherwise resolve from the name (the common case, catalogue names).
        if ($name !== null && ($iso = self::nameToIso2($name)) !== null) {
            return $iso;
        }

        // Legacy fallback: the US/UK folding CountryNormalizer knows about.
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

    /**
     * Flag EMOJI for a country name (built from the two regional-indicator
     * symbols of its ISO code), or '' when unknown. Used to prefix options in
     * the native <select> country pickers, where an <img> flag can't render.
     * Falls back to no glyph on platforms without flag emoji.
     */
    public static function emoji(?string $name, ?string $code = null): string
    {
        $iso = self::iso2($code, $name);
        if ($iso === null || strlen($iso) !== 2) {
            return '';
        }

        return mb_chr(0x1F1E6 + (ord($iso[0]) - 65), 'UTF-8')
            .mb_chr(0x1F1E6 + (ord($iso[1]) - 65), 'UTF-8');
    }

    /** Display country name for an ISO alpha-2 code, e.g. "BE" -> "Belgium". */
    public static function name(?string $iso): ?string
    {
        $iso = strtoupper(trim((string) $iso));
        if (! preg_match('/^[A-Z]{2}$/', $iso)) {
            return null;
        }

        if (isset(self::PREFERRED_NAME[$iso])) {
            return self::PREFERRED_NAME[$iso];
        }

        static $reverse = null;
        if ($reverse === null) {
            $reverse = [];
            foreach (self::NAME_ISO as $name => $code) {
                $reverse[$code] ??= self::titleize($name); // first (primary) name wins
            }
        }

        return $reverse[$iso] ?? null;
    }

    /** Title-case a name while keeping small joining words lower ("and"/"of"/"the"). */
    private static function titleize(string $s): string
    {
        $small = ['and', 'of', 'the'];
        $words = explode(' ', $s);

        return implode(' ', array_map(
            fn ($w, $i) => $i > 0 && in_array($w, $small, true) ? $w : mb_convert_case($w, MB_CASE_TITLE),
            $words,
            array_keys($words),
        ));
    }

    /** Nicer display names where the reverse of NAME_ISO would read awkwardly. */
    private const PREFERRED_NAME = [
        'MM' => 'Myanmar', 'CI' => "Cote d'Ivoire", 'CD' => 'DR Congo', 'CG' => 'Congo',
        'US' => 'United States', 'GB' => 'United Kingdom', 'KR' => 'South Korea',
        'KP' => 'North Korea', 'RU' => 'Russia', 'CZ' => 'Czechia', 'MO' => 'Macau',
        'VN' => 'Vietnam', 'SZ' => 'Eswatini', 'TL' => 'Timor-Leste', 'MK' => 'North Macedonia',
        'VA' => 'Vatican City', 'VC' => 'St Vincent & Grenadines', 'KN' => 'St Kitts & Nevis',
    ];

    /** Map a country name (any common variant) to its ISO 3166-1 alpha-2 code. */
    private static function nameToIso2(string $name): ?string
    {
        $key = self::normalise($name);

        return self::NAME_ISO[$key] ?? null;
    }

    /**
     * Lower-case, trim, drop a leading "the ", strip a parenthetical suffix like
     * "(Virtual)", fold "&", drop punctuation, collapse whitespace.
     */
    private static function normalise(string $name): string
    {
        $n = mb_strtolower(trim($name));
        $n = preg_replace('/\s*\([^)]*\)/', '', $n); // "australia (virtual)" -> "australia"
        $n = preg_replace('/^the\s+/', '', $n);
        $n = str_replace(['&'], ['and'], $n);
        $n = preg_replace('/[.\'`]/', '', $n);
        $n = preg_replace('/\s+/', ' ', $n);

        return trim((string) $n);
    }

    /**
     * Country name (normalised) => ISO 3166-1 alpha-2. Includes common aliases
     * (russia/russian federation, south korea/republic of korea, etc.) so
     * provider naming variants still resolve.
     */
    private const NAME_ISO = [
        'afghanistan' => 'AF', 'aland islands' => 'AX', 'albania' => 'AL', 'algeria' => 'DZ',
        'american samoa' => 'AS', 'andorra' => 'AD', 'angola' => 'AO', 'anguilla' => 'AI',
        'antigua and barbuda' => 'AG', 'argentina' => 'AR', 'armenia' => 'AM', 'aruba' => 'AW',
        'australia' => 'AU', 'austria' => 'AT', 'azerbaijan' => 'AZ', 'bahamas' => 'BS',
        'bahrain' => 'BH', 'bangladesh' => 'BD', 'barbados' => 'BB', 'belarus' => 'BY',
        'belgium' => 'BE', 'belize' => 'BZ', 'benin' => 'BJ', 'bermuda' => 'BM', 'bhutan' => 'BT',
        'bolivia' => 'BO', 'bonaire' => 'BQ', 'bosnia and herzegovina' => 'BA', 'bosnia' => 'BA', 'botswana' => 'BW',
        'brazil' => 'BR', 'british indian ocean territory' => 'IO', 'british virgin islands' => 'VG',
        'brunei' => 'BN', 'brunei darussalam' => 'BN', 'bulgaria' => 'BG', 'burkina faso' => 'BF',
        'burma' => 'MM', 'burundi' => 'BI', 'cabo verde' => 'CV', 'cape verde' => 'CV',
        'cambodia' => 'KH', 'cameroon' => 'CM', 'canada' => 'CA', 'cayman islands' => 'KY',
        'central african republic' => 'CF', 'chad' => 'TD', 'chile' => 'CL', 'china' => 'CN',
        'christmas island' => 'CX', 'cocos islands' => 'CC', 'colombia' => 'CO', 'comoros' => 'KM',
        'congo' => 'CG', 'congo republic' => 'CG', 'republic of the congo' => 'CG',
        'democratic republic of the congo' => 'CD', 'dr congo' => 'CD', 'congo dr' => 'CD',
        'cook islands' => 'CK', 'costa rica' => 'CR', 'cote divoire' => 'CI', 'ivory coast' => 'CI',
        'croatia' => 'HR', 'cuba' => 'CU', 'curacao' => 'CW', 'cyprus' => 'CY',
        'czechia' => 'CZ', 'czech republic' => 'CZ', 'czech' => 'CZ', 'denmark' => 'DK', 'djibouti' => 'DJ',
        'dominica' => 'DM', 'dominican republic' => 'DO', 'ecuador' => 'EC', 'egypt' => 'EG',
        'el salvador' => 'SV', 'salvador' => 'SV', 'equatorial guinea' => 'GQ', 'eritrea' => 'ER', 'estonia' => 'EE',
        'eswatini' => 'SZ', 'swaziland' => 'SZ', 'ethiopia' => 'ET', 'falkland islands' => 'FK',
        'faroe islands' => 'FO', 'fiji' => 'FJ', 'finland' => 'FI', 'france' => 'FR',
        'french guiana' => 'GF', 'french polynesia' => 'PF', 'gabon' => 'GA', 'gambia' => 'GM',
        'georgia' => 'GE', 'germany' => 'DE', 'ghana' => 'GH', 'gibraltar' => 'GI', 'greece' => 'GR',
        'greenland' => 'GL', 'grenada' => 'GD', 'guadeloupe' => 'GP', 'guam' => 'GU',
        'guatemala' => 'GT', 'guernsey' => 'GG', 'guinea' => 'GN', 'guinea-bissau' => 'GW',
        'guinea bissau' => 'GW', 'guyana' => 'GY', 'haiti' => 'HT', 'honduras' => 'HN',
        'hong kong' => 'HK', 'hungary' => 'HU', 'iceland' => 'IS', 'india' => 'IN',
        'indonesia' => 'ID', 'iran' => 'IR', 'iraq' => 'IQ', 'ireland' => 'IE', 'isle of man' => 'IM',
        'israel' => 'IL', 'italy' => 'IT', 'jamaica' => 'JM', 'japan' => 'JP', 'jersey' => 'JE',
        'jordan' => 'JO', 'kazakhstan' => 'KZ', 'kenya' => 'KE', 'kiribati' => 'KI',
        'kosovo' => 'XK', 'kuwait' => 'KW', 'kyrgyzstan' => 'KG', 'laos' => 'LA',
        'latvia' => 'LV', 'lebanon' => 'LB', 'lesotho' => 'LS', 'liberia' => 'LR', 'libya' => 'LY',
        'liechtenstein' => 'LI', 'lithuania' => 'LT', 'luxembourg' => 'LU', 'macau' => 'MO',
        'macao' => 'MO', 'madagascar' => 'MG', 'malawi' => 'MW', 'malaysia' => 'MY',
        'maldives' => 'MV', 'mali' => 'ML', 'malta' => 'MT', 'marshall islands' => 'MH',
        'martinique' => 'MQ', 'mauritania' => 'MR', 'mauritius' => 'MU', 'mayotte' => 'YT',
        'mexico' => 'MX', 'micronesia' => 'FM', 'moldova' => 'MD', 'monaco' => 'MC',
        'mongolia' => 'MN', 'montenegro' => 'ME', 'montserrat' => 'MS', 'morocco' => 'MA',
        'mozambique' => 'MZ', 'myanmar' => 'MM', 'namibia' => 'NA', 'nauru' => 'NR', 'nepal' => 'NP',
        'netherlands' => 'NL', 'new caledonia' => 'NC', 'new zealand' => 'NZ', 'nicaragua' => 'NI',
        'niger' => 'NE', 'nigeria' => 'NG', 'niue' => 'NU', 'north korea' => 'KP',
        'north macedonia' => 'MK', 'macedonia' => 'MK', 'northern mariana islands' => 'MP',
        'norway' => 'NO', 'oman' => 'OM', 'pakistan' => 'PK', 'palau' => 'PW', 'palestine' => 'PS',
        'panama' => 'PA', 'papua new guinea' => 'PG', 'papua' => 'PG', 'paraguay' => 'PY', 'peru' => 'PE',
        'holland' => 'NL',
        'philippines' => 'PH', 'poland' => 'PL', 'portugal' => 'PT', 'puerto rico' => 'PR',
        'qatar' => 'QA', 'reunion' => 'RE', 'romania' => 'RO', 'russia' => 'RU',
        'russian federation' => 'RU', 'rwanda' => 'RW', 'saint barthelemy' => 'BL',
        'saint kitts and nevis' => 'KN', 'saint lucia' => 'LC', 'saint martin' => 'MF',
        'saint pierre and miquelon' => 'PM', 'saint vincent and the grenadines' => 'VC',
        'samoa' => 'WS', 'san marino' => 'SM', 'sao tome and principe' => 'ST',
        'saudi arabia' => 'SA', 'senegal' => 'SN', 'serbia' => 'RS', 'seychelles' => 'SC',
        'sierra leone' => 'SL', 'singapore' => 'SG', 'sint maarten' => 'SX', 'slovakia' => 'SK',
        'slovenia' => 'SI', 'solomon islands' => 'SB', 'somalia' => 'SO', 'south africa' => 'ZA',
        'south korea' => 'KR', 'republic of korea' => 'KR', 'korea' => 'KR', 'south sudan' => 'SS',
        'spain' => 'ES', 'sri lanka' => 'LK', 'sudan' => 'SD', 'suriname' => 'SR', 'sweden' => 'SE',
        'switzerland' => 'CH', 'syria' => 'SY', 'taiwan' => 'TW', 'tajikistan' => 'TJ',
        'tanzania' => 'TZ', 'thailand' => 'TH', 'timor-leste' => 'TL', 'timor leste' => 'TL',
        'east timor' => 'TL', 'togo' => 'TG', 'tokelau' => 'TK', 'tonga' => 'TO',
        'trinidad and tobago' => 'TT', 'tunisia' => 'TN', 'turkey' => 'TR', 'turkiye' => 'TR',
        'turkmenistan' => 'TM', 'turks and caicos islands' => 'TC', 'tuvalu' => 'TV',
        'uganda' => 'UG', 'ukraine' => 'UA', 'united arab emirates' => 'AE', 'uae' => 'AE',
        'united kingdom' => 'GB', 'great britain' => 'GB', 'england' => 'GB',
        'united states' => 'US', 'united states of america' => 'US', 'usa' => 'US',
        'uruguay' => 'UY', 'uzbekistan' => 'UZ', 'vanuatu' => 'VU', 'vatican city' => 'VA',
        'venezuela' => 'VE', 'vietnam' => 'VN', 'viet nam' => 'VN', 'wallis and futuna' => 'WF',
        'western sahara' => 'EH', 'yemen' => 'YE', 'zambia' => 'ZM', 'zimbabwe' => 'ZW',
        'us virgin islands' => 'VI', 'united states virgin islands' => 'VI',
    ];
}
