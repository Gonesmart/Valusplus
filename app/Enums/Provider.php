<?php

namespace App\Enums;

/**
 * The database stores the real provider value ('smspool' / 'getatext').
 * This enum is the SINGLE source of truth for how that value is labelled.
 *
 * - label()      → PUBLIC-facing. NEVER reveals the real supplier. Users only
 *                  ever see "USA" / "International" so they can't buy direct
 *                  and cut us out.
 * - adminLabel() → the real supplier name, for admin panel / reports / internal
 *                  logs only.
 *
 * Never hardcode either label in a view — always go through here.
 */
enum Provider: string
{
    case SmsPool = 'smspool';
    case GetAText = 'getatext';
    case Daisy = 'daisy';
    case Hero = 'hero';

    public function label(): string
    {
        return match ($this) {
            self::GetAText, self::Daisy => 'USA',
            self::SmsPool, self::Hero => 'International',
        };
    }

    public function adminLabel(): string
    {
        return match ($this) {
            self::SmsPool => 'SMSPool',
            self::GetAText => 'Get A Text',
            self::Daisy => 'Daisy (daisysms.io)',
            self::Hero => 'Hero (hero-sms.com)',
        };
    }

    /**
     * Public label from a raw stored string. Falls back to "International"
     * (the safe, non-revealing default) for anything unrecognised — never
     * echoes an unknown raw value back to the user.
     */
    public static function displayName(?string $value): string
    {
        return self::tryFrom((string) $value)?->label() ?? 'International';
    }

    /**
     * Admin/internal label from a raw stored string.
     */
    public static function adminName(?string $value): string
    {
        return self::tryFrom((string) $value)?->adminLabel() ?? (string) $value;
    }
}
