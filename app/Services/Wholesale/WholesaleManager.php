<?php

namespace App\Services\Wholesale;

use App\Contracts\WholesaleProvider;
use InvalidArgumentException;

/**
 * Resolves a wholesale provider key (as stored on a product's
 * external_provider) to its concrete adapter, from config/wholesale.php. Adding
 * a wholesaler is one class + one config entry; nothing else changes.
 */
class WholesaleManager
{
    /** @return array<int, string> keys of enabled providers */
    public function enabledKeys(): array
    {
        return collect(config('wholesale', []))
            ->filter(fn ($cfg) => (bool) ($cfg['enabled'] ?? false))
            ->keys()
            ->all();
    }

    public function isEnabled(string $key): bool
    {
        return (bool) config("wholesale.{$key}.enabled", false);
    }

    /** Admin-only display name for a provider key. */
    public function label(string $key): string
    {
        return (string) config("wholesale.{$key}.label", ucfirst($key));
    }

    public function driver(string $key): WholesaleProvider
    {
        $config = config("wholesale.{$key}");

        if (! is_array($config) || ! isset($config['class'])) {
            throw new InvalidArgumentException("Unknown wholesale provider [{$key}].");
        }

        return app()->makeWith($config['class'], ['config' => $config]);
    }
}
