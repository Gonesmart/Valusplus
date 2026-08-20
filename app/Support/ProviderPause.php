<?php

namespace App\Support;

use App\Enums\Provider;
use App\Models\Setting;

/**
 * Admin kill-switch for a single upstream provider. A paused provider is
 * excluded from the storefront quote and the buy waterfall (CanonicalCatalog),
 * so no NEW rental is ever routed to it, without touching the others. It does
 * NOT stop status polling, cancels or refunds of orders already placed on that
 * provider, so a code can still arrive (or a refund be issued) for in-flight
 * rentals. Catalogue sync and the readiness check are also unaffected.
 *
 * Backed by one Setting per provider (mirrors ProviderBalanceAlert), so it's
 * a plain boolean flag with no migration.
 */
class ProviderPause
{
    private static function key(string $provider): string
    {
        return "provider_paused_{$provider}";
    }

    public static function isPaused(string $provider): bool
    {
        return (bool) (int) Setting::get(self::key($provider), 0);
    }

    public static function pause(string $provider): void
    {
        Setting::set(self::key($provider), '1');
    }

    public static function resume(string $provider): void
    {
        Setting::set(self::key($provider), '0');
    }

    /**
     * Paused provider keys among the known providers.
     *
     * @return array<int, string>
     */
    public static function paused(): array
    {
        return collect(Provider::cases())
            ->map(fn (Provider $p): string => $p->value)
            ->filter(fn (string $key): bool => self::isPaused($key))
            ->values()
            ->all();
    }
}
