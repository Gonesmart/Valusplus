<?php

namespace App\Support;

/**
 * Best-effort brand logo for an SMS service name. Provider service names are
 * messy ("Facebook / Meta Viewpoints", "Google,youtube,Gmail", "208", "Any
 * other"), so this makes a conservative guess at the brand's domain and hands
 * back a logo URL. The caller renders it over a letter-avatar fallback: when the
 * guess is wrong or there is no match, the logo 404s and the letter shows.
 */
class ServiceLogo
{
    /** Generic / non-brand names that should never get a logo. */
    private const SKIP = [
        'any other', 'other', 'others', 'not listed', 'notlisted', 'non listed',
        'virtual', 'full', 'rental', 'test', 'unknown', 'n/a', 'na',
    ];

    /** Guess a domain from a service name, or null if it isn't brand-like. */
    public static function domain(?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        // Take the first brand token before a separator ("/", ",", "|", "+").
        $token = preg_split('#[/,|+]#', $name)[0] ?? $name;
        $token = trim(mb_strtolower($token));

        if ($token === '' || in_array($token, self::SKIP, true)) {
            return null;
        }

        // Already looks like a domain (e.g. "battle.net"): use it verbatim.
        if (str_contains($token, '.')) {
            $domain = preg_replace('/\s+/', '', $token);

            return preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', (string) $domain) ? $domain : null;
        }

        // Otherwise slugify and assume a .com. Skip purely numeric / too-short
        // names, which are never brands.
        $slug = preg_replace('/[^a-z0-9]/', '', $token);
        if ($slug === null || strlen($slug) < 2 || ctype_digit($slug)) {
            return null;
        }

        return $slug.'.com';
    }

    /** A logo URL for the name, or null when no sensible guess exists. */
    public static function url(?string $name): ?string
    {
        $domain = self::domain($name);

        // DuckDuckGo's favicon service is fast, unlimited and returns the brand
        // icon for real domains. (Clearbit's logo API was discontinued.) A wrong
        // guess just yields a plain icon; junk/numeric names never reach here.
        return $domain ? 'https://icons.duckduckgo.com/ip3/'.$domain.'.ico' : null;
    }
}
