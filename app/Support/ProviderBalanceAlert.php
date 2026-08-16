<?php

namespace App\Support;

use App\Enums\Provider;
use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Tracks which SMS providers have run OUT OF FUNDS, so the admin bell can warn
 * about it. Event-driven, no threshold and no polling: a provider is flagged
 * the moment it actually rejects a rent with NO_MONEY/NO_BALANCE (i.e. it can't
 * fund a sale, effectively zero), and cleared on the next successful sale from
 * it (or when a live balance check reads a positive balance).
 */
class ProviderBalanceAlert
{
    private static function key(string $provider): string
    {
        return "provider_empty_{$provider}";
    }

    /** Mark a provider empty (keeps the original "since" timestamp if already set). */
    public static function flagEmpty(string $provider): void
    {
        if ((string) Setting::get(self::key($provider), '') === '') {
            Setting::set(self::key($provider), now()->toIso8601String());
        }
    }

    /** Clear the empty flag (a sale went through, or a balance check was positive). */
    public static function clear(string $provider): void
    {
        if ((string) Setting::get(self::key($provider), '') !== '') {
            Setting::set(self::key($provider), '');
        }
    }

    /**
     * Providers currently flagged empty, with their real (admin) name and when.
     *
     * @return array<int, array{provider: string, label: string, since: Carbon}>
     */
    public static function flagged(): array
    {
        $out = [];
        foreach (Provider::cases() as $provider) {
            $ts = (string) Setting::get(self::key($provider->value), '');
            if ($ts !== '') {
                $out[] = [
                    'provider' => $provider->value,
                    'label' => $provider->adminLabel(),
                    'since' => Carbon::parse($ts),
                ];
            }
        }

        return $out;
    }
}
