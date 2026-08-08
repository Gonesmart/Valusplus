<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::rememberForever(
            "settings.{$key}",
            fn () => static::query()->where('key', $key)->value('value') ?? $default,
        );
    }

    public static function set(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);

        Cache::forget("settings.{$key}");
    }

    /**
     * Store a secret encrypted at rest. The plaintext NEVER touches the DB —
     * only the ciphertext lives in `settings.value`. Used for every
     * admin-settable key: the SMS providers (smspool_api_key /
     * getatext_api_key / daisy_api_key / hero_api_key), TransactPay
     * (transactpay_public_key / transactpay_secret_key /
     * transactpay_encryption_key), and NOWPayments (nowpayments_api_key /
     * nowpayments_ipn_secret). Resolution order at read time (see
     * getSecret()'s callers, e.g. TransactPayService/NowPaymentsService) is
     * always: admin-set encrypted Setting first, then a .env/config fallback
     * — a key is never required to live in Settings, but if it's there it
     * wins over .env.
     */
    public static function setSecret(string $key, string $plain): void
    {
        static::set($key, Crypt::encryptString($plain));
    }

    /**
     * Decrypt a stored secret. Returns null if unset or if the ciphertext can't
     * be decrypted (e.g. APP_KEY rotated) — callers fall back to config/.env.
     * This is the ONLY method that ever returns the real key, and it is called
     * server-side only (provider adapters); it is never surfaced to a view.
     *
     * Note the APP_KEY-rotation case degrades SILENTLY: an undecryptable
     * value here just falls back to .env, with nothing logged. If a key
     * "mysteriously stops working" right after a deploy that rotated
     * APP_KEY, check here first — every admin-saved secret in Settings is
     * now unreadable and quietly running on whatever (if anything) is in
     * .env instead.
     */
    public static function getSecret(string $key): ?string
    {
        try {
            $cipher = static::get($key);
        } catch (QueryException) {
            // DB/table unavailable (e.g. provider adapter constructed before
            // migrations run) — fall back to the .env key rather than crash.
            return null;
        }

        if (! is_string($cipher) || $cipher === '') {
            return null;
        }

        try {
            return Crypt::decryptString($cipher);
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * A safe-to-display hint for a stored secret: a fixed dot run plus the last
     * 3 characters (e.g. "••••••••3Qm"). Returns null when unset. The full key
     * is never reconstructable from this — it exists so the admin can confirm
     * *a* key is stored and recognise which one, without ever rendering it.
     */
    public static function maskedSecret(string $key): ?string
    {
        $plain = static::getSecret($key);

        if ($plain === null || $plain === '') {
            return null;
        }

        return str_repeat('•', 8).substr($plain, -3);
    }
}
