<?php

namespace App\Enums;

/**
 * The database stores the real eSIM provider key ('esim_access' / 'esim_go').
 * This enum is the SINGLE source of truth for how that value is labelled,
 * mirroring App\Enums\Provider for the SMS side.
 *
 * - label()      → PUBLIC-facing. NEVER reveals the real supplier. Customers
 *                  only ever see a neutral "Global eSIM" so they can't buy
 *                  direct and cut us out.
 * - adminLabel() → the real supplier name, for admin panel / reports only.
 *
 * Never hardcode either label in a view, always go through here.
 */
enum EsimProvider: string
{
    case EsimAccess = 'esim_access';
    case EsimGo = 'esim_go';

    /**
     * Public mask. Both providers surface as the same neutral brand so the
     * customer can never tell which upstream fulfilled their eSIM.
     */
    public function label(): string
    {
        return 'Global eSIM';
    }

    public function adminLabel(): string
    {
        return match ($this) {
            self::EsimAccess => 'eSIM Access',
            self::EsimGo => 'eSIM Go',
        };
    }

    /**
     * Public label from a raw stored string. Falls back to the neutral brand
     * for anything unrecognised, never echoes an unknown raw value.
     */
    public static function displayName(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? 'Global eSIM';
    }

    public static function adminName(?string $value): string
    {
        return self::tryFrom((string) $value)?->adminLabel() ?? (string) $value;
    }
}
