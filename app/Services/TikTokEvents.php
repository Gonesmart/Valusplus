<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Server-side TikTok Events API (v1.3) sender. Complements the browser pixel
 * (partials/tiktok-pixel): the pixel fires from the customer's browser, this
 * fires the SAME event from our server so TikTok still receives it when the
 * browser blocks the pixel (ad-blockers, no-JS, iOS). Both carry the same
 * `event_id` so TikTok DEDUPLICATES them into one conversion.
 *
 * Resolution order (matches the rest of the platform): admin-set Settings win,
 * then a config/.env fallback. Pixel ID is a plain Setting; the access token is
 * an encrypted secret (Setting::getSecret / config('services.tiktok...')).
 *
 * Never throws to the caller: a marketing pixel must never break a signup.
 */
class TikTokEvents
{
    private const ENDPOINT = 'https://business-api.tiktok.com/open_api/v1.3/event/track/';

    /** Both the Pixel ID and an access token must be present to send. */
    public function enabled(): bool
    {
        return $this->pixelId() !== '' && $this->token() !== '';
    }

    public function pixelId(): string
    {
        $fromSetting = trim((string) Setting::get('tiktok_pixel_id', ''));

        return $fromSetting !== '' ? $fromSetting : (string) config('services.tiktok.pixel_id', '');
    }

    private function token(): string
    {
        $fromSetting = Setting::getSecret('tiktok_events_api_token');

        return $fromSetting !== null && $fromSetting !== ''
            ? $fromSetting
            : (string) config('services.tiktok.events_api_token', '');
    }

    /**
     * Send one server-side event. `$context` may carry email, external_id, ip,
     * user_agent and url, all optional. Personally-identifying fields (email,
     * external_id) are SHA-256 hashed here, per TikTok's requirement, IP and
     * user agent are sent as-is. Returns true only on a 2xx with code 0.
     *
     * Call this from a dispatch(...)->afterResponse() so it never adds latency
     * to the request the customer is waiting on.
     */
    public function track(string $event, string $eventId, array $context = []): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        $user = array_filter([
            'email' => $this->hash($context['email'] ?? null),
            'external_id' => $this->hash($context['external_id'] ?? null),
            'ip' => $context['ip'] ?? null,
            'user_agent' => $context['user_agent'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $payload = [
            'event_source' => 'web',
            'event_source_id' => $this->pixelId(),
            'data' => [array_filter([
                'event' => $event,
                'event_time' => now()->timestamp,
                'event_id' => $eventId,
                'user' => $user ?: null,
                'page' => isset($context['url']) ? ['url' => $context['url']] : null,
            ], fn ($v) => $v !== null)],
        ];

        try {
            $response = Http::timeout(8)
                ->withHeaders(['Access-Token' => $this->token()])
                ->post(self::ENDPOINT, $payload);

            $code = $response->json('code');

            if ($response->successful() && $code === 0) {
                return true;
            }

            Log::warning('TikTok Events API rejected an event', [
                'event' => $event,
                'status' => $response->status(),
                'code' => $code,
                'message' => $response->json('message'),
            ]);
        } catch (Throwable $e) {
            Log::warning('TikTok Events API request failed', ['event' => $event, 'message' => $e->getMessage()]);
        }

        return false;
    }

    /** Normalise (trim + lowercase) then SHA-256 hash a PII value. */
    private function hash(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return hash('sha256', mb_strtolower(trim($value)));
    }
}
