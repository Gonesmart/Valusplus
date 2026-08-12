<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The admin-managed promo banner shown on Buy a Number (above the search). All
 * copy and the button target are Settings, and the whole thing is behind an
 * on/off toggle. Blank fields fall back to the defaults below.
 */
class Advert
{
    public const DEFAULT_HEADING = 'START YOUR OWN SMS RESELLING BUSINESS';
    public const DEFAULT_BODY = 'Get a website like this built for you. Sell sms to your own customers.';
    public const DEFAULT_BUTTON_TEXT = 'START NOW';

    public static function enabled(): bool
    {
        return (bool) (int) Setting::get('advert_enabled', 0);
    }

    public static function heading(): string
    {
        return self::value('advert_heading', self::DEFAULT_HEADING);
    }

    public static function body(): string
    {
        return self::value('advert_body', self::DEFAULT_BODY);
    }

    public static function buttonText(): string
    {
        return self::value('advert_button_text', self::DEFAULT_BUTTON_TEXT);
    }

    /** Button link. Falls back to the support Telegram when the admin leaves it blank. */
    public static function buttonUrl(): string
    {
        return self::value('advert_button_url', (string) config('support.telegram', '#'));
    }

    /** Everything a view needs, in one array. */
    public static function data(): array
    {
        return [
            'heading' => self::heading(),
            'body' => self::body(),
            'button_text' => self::buttonText(),
            'button_url' => self::buttonUrl(),
        ];
    }

    private static function value(string $key, string $default): string
    {
        $v = trim((string) Setting::get($key, ''));

        return $v !== '' ? $v : $default;
    }
}
