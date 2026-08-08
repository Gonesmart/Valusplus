<?php

namespace App\Services\Providers\Concerns;

use App\Enums\OrderStatus;
use App\Exceptions\Providers\ProviderApiException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The parts of the classic SMS-Activate query-string dialect that Daisy and Hero
 * genuinely share (confirmed against both providers' official docs): the plain-text
 * `getNumber` / `getStatus` response shapes and the sentinel error strings. Each
 * provider's own class still handles its own auth param name, done/cancel actions
 * (these differ: Daisy uses `setStatus` text sentinels, Hero uses dedicated
 * `finishActivation`/`cancelActivation` actions returning HTTP 204) — no inheritance
 * coupling, just this shared parsing.
 */
trait InteractsWithSmsActivateApi
{
    /**
     * Every call is logged — action, params (never api_key, which is merged in
     * separately and never included in $params), status, and a truncated raw body.
     * Added after a live sync silently returned 0 rows with no error surfaced
     * anywhere; this is what makes the actual provider response visible without
     * guessing. key_length (never the key itself) helps rule a stored-key issue
     * in/out without ever logging a secret.
     *
     * @param  array<string, mixed>  $params
     */
    private function requestSmsActivate(string $baseUrl, string $apiKey, string $action, array $params = []): Response
    {
        $response = Http::get($baseUrl, array_merge(['api_key' => $apiKey, 'action' => $action], $params));

        Log::info('sms_activate.request', [
            'provider' => static::class,
            'base_url' => $baseUrl,
            'action' => $action,
            'params' => $params,
            'key_length' => strlen($apiKey),
            'status' => $response->status(),
            'body_preview' => Str::limit($response->body(), 500),
        ]);

        return $response;
    }

    /**
     * Parses "ACCESS_NUMBER:<id>:<phone>".
     *
     * @return array{id: string, phone: string}
     */
    private function parseAccessNumber(string $body): array
    {
        $parts = explode(':', trim($body));

        if (count($parts) < 3 || $parts[0] !== 'ACCESS_NUMBER') {
            throw new RuntimeException("Unexpected ACCESS_NUMBER response: [{$body}].");
        }

        return ['id' => $parts[1], 'phone' => $parts[2]];
    }

    /**
     * Parses "STATUS_OK:<code>" / "STATUS_WAIT_CODE" / "STATUS_CANCEL" /
     * "NO_ACTIVATION" — the identical getStatus dialect both providers use.
     *
     * @return array{status: OrderStatus, code: ?string}
     */
    private function parseStatus(string $body): array
    {
        $body = trim($body);

        return match (true) {
            str_starts_with($body, 'STATUS_OK:') => [
                'status' => OrderStatus::Completed,
                'code' => substr($body, strlen('STATUS_OK:')),
            ],
            $body === 'STATUS_WAIT_CODE' => ['status' => OrderStatus::Pending, 'code' => null],
            $body === 'STATUS_CANCEL' => ['status' => OrderStatus::Cancelled, 'code' => null],
            $body === 'NO_ACTIVATION' => throw new ProviderApiException('NO_ACTIVATION', 'Activation not found or already resolved.'),
            default => throw new RuntimeException("Unexpected getStatus response: [{$body}]."),
        };
    }

    /**
     * Throws a typed ProviderApiException for a known sentinel error string. Callers
     * check this BEFORE attempting to parse a success response (ACCESS_NUMBER: etc).
     * Union of both providers' documented error sentinels — harmless for either to
     * check the full set, since a given provider only ever returns its own.
     */
    private function assertNotSentinelError(string $body): void
    {
        $body = trim($body);

        $messages = [
            'MAX_PRICE_EXCEEDED' => 'The current price exceeds the configured maximum.',
            'NO_NUMBERS' => 'No numbers available for this service/country.',
            'TOO_MANY_ACTIVE_RENTALS' => 'Too many active rentals — finish or cancel one first.',
            'NO_MONEY' => 'Insufficient provider balance.',
            'NO_BALANCE' => 'Insufficient provider balance.',
            'BAD_KEY' => 'Invalid provider API key.',
            'BANNED' => 'Provider account is banned or temporarily suspended.',
            'CHANNELS_LIMIT' => 'Reached the maximum number of concurrent requests.',
            'BAD_ACTION' => 'Invalid provider API action.',
            'BAD_SERVICE' => 'Incorrect service code.',
        ];

        if (isset($messages[$body])) {
            throw new ProviderApiException($body, $messages[$body]);
        }
    }

    /**
     * Hero's JSON-returning endpoints (getCountries/getServicesList/getPrices/
     * getNumberV2/etc, confirmed against a live BAD_KEY response) report errors as
     * a JSON object — `{"title":"BAD_KEY","details":"Unauthorized"}` — a completely
     * different shape from the plain-text sentinel dialect assertNotSentinelError()
     * checks. Without this, such a response either silently decodes into "0 rows"
     * (an array-shaped lookup on it just finds nothing) or crashes deep in a
     * downstream map() with a confusing type error — neither surfaces the real
     * problem. Silently no-ops for any body that isn't this shape.
     */
    private function assertNotJsonError(string $body): void
    {
        $decoded = json_decode(trim($body), true);

        if (! is_array($decoded)) {
            return;
        }

        $title = $decoded['title'] ?? $decoded['error'] ?? null;

        if ($title === null) {
            return;
        }

        $details = $decoded['details'] ?? $decoded['message'] ?? null;

        throw new ProviderApiException(
            (string) $title,
            $details !== null ? "{$title}: {$details}" : (string) $title,
        );
    }
}
