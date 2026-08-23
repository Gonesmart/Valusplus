<?php

namespace App\Support;

use App\Models\Setting;
use Throwable;

/**
 * A small rolling log of the most recent provider fulfilment failures, so the
 * admin can see WHY a purchase fell through ("temporarily unavailable") without
 * SSHing into the server, LOG_LEVEL=error hides the waterfall's warning line in
 * production.
 *
 * Stored as a JSON STRING in one Setting (not an array/object): the database
 * cache store can deserialise a cached object to __PHP_Incomplete_Class in
 * production (see memory valusplus-cache-objects), so we keep the cached value
 * a plain scalar and decode it ourselves. Timestamps are ISO strings for the
 * same reason (never a Carbon instance). No migration needed.
 */
class ProviderFailureLog
{
    private const KEY = 'provider_failure_log';

    /** Most recent failures kept; older ones roll off. */
    private const MAX = 30;

    /**
     * Record one failed provider attempt. Never throws, a diagnostics write must
     * never break a purchase, so any storage error is swallowed.
     */
    public static function record(string $provider, string $sentinel, string $message, ?string $service = null, ?string $country = null): void
    {
        try {
            $entries = self::recent();

            array_unshift($entries, [
                'at' => now()->toIso8601String(),
                'provider' => $provider,
                'sentinel' => $sentinel,
                // Trim the raw provider message so one long error can't bloat the
                // Setting row; the sentinel already carries the machine reason.
                'message' => mb_substr(trim($message), 0, 200),
                'service' => $service,
                'country' => $country,
            ]);

            Setting::set(self::KEY, json_encode(array_slice($entries, 0, self::MAX)));
        } catch (Throwable) {
            // Diagnostics are best-effort; a failure here is never surfaced.
        }
    }

    /**
     * The recent failures, newest first.
     *
     * @return array<int, array{at: string, provider: string, sentinel: string, message: string, service: ?string, country: ?string}>
     */
    public static function recent(int $limit = self::MAX): array
    {
        $raw = Setting::get(self::KEY);

        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? array_slice($decoded, 0, $limit) : [];
    }

    /** Clear the log (admin action). */
    public static function clear(): void
    {
        Setting::set(self::KEY, '');
    }
}
