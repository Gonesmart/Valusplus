<?php

namespace App\Services\Providers;

use App\Contracts\SmsProviderInterface;
use App\Contracts\SupportsCatalogSync;
use App\DataTransferObjects\OrderStatusResult;
use App\DataTransferObjects\PurchasedNumber;
use App\Exceptions\Providers\ProviderApiException;
use App\Models\Setting;
use App\Services\Providers\Concerns\InteractsWithSmsActivateApi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Daisy (official daisysms.io) — https://daisysms.io/stubs/handler_api.php. Classic
 * SMS-Activate query-string dialect, auth via `api_key` query param. LIVE key, no
 * sandbox — see the "Provider keys" guardrail in CLAUDE.md. This is the OFFICIAL API;
 * do not confuse with the RockySMS Daisy clone under reference/rockysms/api/daisy.php,
 * which CLAUDE.md explicitly keeps off-limits.
 *
 * USA numbers only, USD balance. Daisy surge-prices, so every rent call must carry
 * max_price — enforced defensively here even though OrderService::purchaseNumber()
 * already injects it centrally for every provider flagged requires_max_price.
 */
class DaisyProvider implements SmsProviderInterface, SupportsCatalogSync
{
    use InteractsWithSmsActivateApi;

    private readonly string $baseUrl;

    private readonly string $key;

    public function __construct(?string $key = null, ?string $baseUrl = null)
    {
        // Key resolution: an explicit constructor arg wins (test seam), then the
        // admin-set encrypted key in Settings, then the .env/config fallback.
        $this->key = $key ?? (Setting::getSecret('daisy_api_key') ?: (string) config('services.daisy.key'));
        $this->baseUrl = $baseUrl ?? (string) config('services.daisy.base_url');
    }

    /**
     * NOTE: Daisy's getPricesVerification/getPrices don't include a human service
     * name — only the shortcode. The code is used as the name until services are
     * mapped via the admin Services & Pricing page.
     */
    public function getServices(): Collection
    {
        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'getPricesVerification');
        $body = $response->body();

        $this->assertNotSentinelError($body);
        $this->assertNotJsonError($body);

        return collect(array_keys($this->decodeJsonBody($body)))
            ->map(fn (string $code): array => ['code' => $code, 'name' => $code]);
    }

    /**
     * Daisy has no country selection — USA only, same convention as GetATextProvider.
     */
    public function getCountries(): Collection
    {
        return collect([
            ['code' => 'US', 'name' => 'United States'],
        ]);
    }

    /**
     * CONFIRMED from a live getPricesVerification response (2026-07-23): the shape
     * is FLAT — {"<serviceCode>": {"cost": ..., "count": ..., "multi": ...}} — no
     * country nesting at all (Daisy is USA-only, so there's no country dimension
     * to nest under, unlike the docs' generic "service => country => data"
     * description). This replaces an earlier, wrong assumption of a nested
     * country level, which silently dropped every real row in production.
     */
    public function getPrice(string $countryCode, string $serviceCode): float
    {
        $this->assertUsa($countryCode);

        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'getPricesVerification');
        $body = $response->body();

        $this->assertNotSentinelError($body);
        $this->assertNotJsonError($body);

        $data = $this->decodeJsonBody($body);

        return (float) ($data[$serviceCode]['cost'] ?? 0);
    }

    public function purchaseNumber(string $countryCode, string $serviceCode, array $options = []): PurchasedNumber
    {
        $this->assertUsa($countryCode);

        if (! isset($options['max_price'])) {
            throw new InvalidArgumentException('Daisy requires max_price on every rent call.');
        }

        $params = array_filter([
            'service' => $serviceCode,
            'max_price' => $options['max_price'],
            'areas' => isset($options['areas']) ? implode(',', (array) $options['areas']) : null,
            'carriers' => isset($options['carriers']) ? implode(',', (array) $options['carriers']) : null,
        ], fn (mixed $value): bool => $value !== null);

        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'getNumber', $params);
        $body = trim($response->body());

        $this->assertNotSentinelError($body);
        $parsed = $this->parseAccessNumber($body);

        // Unlike SMSPool/Get A Text/Hero, Daisy's official getNumber response
        // carries no expiry/duration field at all — confirmed directly
        // against the docs: the response is just ACCESS_NUMBER:id:phone, no
        // timing data (the docs' "Long-term rentals / LTR" section, which
        // might, covers a different, unused request shape — not this one).
        // There is therefore nothing from the provider to take a min() of;
        // this always resolves to our own ceiling. Kept as a named variable
        // for structural symmetry with the other three providers, not
        // because a provider value is ever compared here.
        $ourExpiry = Carbon::now()->addMinutes((int) config('providers.daisy.rental_ttl_minutes', 20));

        return new PurchasedNumber(
            providerOrderId: $parsed['id'],
            phoneNumber: $parsed['phone'],
            cost: (float) ($response->header('X-Price') ?: 0),
            expiresAt: $ourExpiry,
        );
    }

    public function checkStatus(string $providerOrderId): OrderStatusResult
    {
        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'getStatus', ['id' => $providerOrderId]);
        $body = trim($response->body());

        $this->assertNotSentinelError($body);
        $parsed = $this->parseStatus($body);

        return new OrderStatusResult(status: $parsed['status'], code: $parsed['code'], fullCode: $parsed['code']);
    }

    public function cancelOrder(string $providerOrderId): bool
    {
        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'setStatus', [
            'id' => $providerOrderId,
            'status' => 8,
        ]);

        return trim($response->body()) === 'ACCESS_CANCEL';
    }

    /**
     * Daisy's docs describe no resend-SMS concept — unsupported by design, same as
     * GetATextProvider::resend().
     */
    public function resend(string $providerOrderId): bool
    {
        return false;
    }

    public function getBalance(): float
    {
        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'getBalance');
        $body = trim($response->body());

        $this->assertNotSentinelError($body);

        if (! str_starts_with($body, 'ACCESS_BALANCE:')) {
            return 0.0;
        }

        return (float) substr($body, strlen('ACCESS_BALANCE:'));
    }

    /**
     * CONFIRMED from a live getPricesVerification response (2026-07-23): FLAT —
     * {"<serviceCode>": {"cost": ..., "count": ..., "multi": ...}} — no country
     * nesting at all (Daisy is USA-only; synthesizes the single 'US' country
     * locally, same as getCountries()). `multi` (multi-SMS support) isn't
     * captured — nothing in this schema uses it yet; only cost/count matter.
     *
     * This replaces an earlier, wrong assumption of a nested country level
     * (inferred from the docs' generic "service => country => data" wording).
     * The step-by-step logging below was what pinpointed it: the request was
     * genuinely being sent and logged, and 224 service codes decoded correctly —
     * the bug was entirely in the row-builder, which looked for a nested map that
     * doesn't exist, got the `cost` float back from reset() instead, failed the
     * is_array() check, and silently dropped every row.
     */
    public function syncCatalog(): Collection
    {
        Log::info('daisy.sync_catalog.enter', [
            'file' => __FILE__,
            'file_modified_at' => date('Y-m-d H:i:s', filemtime(__FILE__)),
            'file_md5' => md5_file(__FILE__),
            'base_url' => $this->baseUrl,
            'key_length' => strlen($this->key),
        ]);

        try {
            $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'getPricesVerification');
            $body = $response->body();

            Log::info('daisy.sync_catalog.response', [
                'status' => $response->status(),
                'body_preview' => Str::limit($body, 500),
            ]);

            // Previously missing here — a BAD_KEY (or any other sentinel) response
            // doesn't start with '{', so decodeJsonBody() silently returned [] and
            // the command reported "Synced 0 catalog row(s)" with no indication
            // anything was wrong. Now throws a typed, loggable ProviderApiException.
            $this->assertNotSentinelError($body);
            $this->assertNotJsonError($body);

            $data = $this->decodeJsonBody($body);

            Log::info('daisy.sync_catalog.decoded', [
                'service_code_count' => count($data),
                'service_codes' => array_slice(array_keys($data), 0, 10),
            ]);

            $rows = collect($data)
                ->filter(fn (array $entry): bool => (int) ($entry['count'] ?? 0) > 0)
                ->map(fn (array $entry, string $serviceCode): array => [
                    'provider_service_code' => $serviceCode,
                    'service_name' => $serviceCode,
                    'provider_country_code' => 'US',
                    'country_name' => 'United States',
                    'cost' => (float) ($entry['cost'] ?? 0),
                ])
                ->values();

            Log::info('daisy.sync_catalog.result', ['row_count' => $rows->count()]);

            return $rows;
        } catch (Throwable $e) {
            // Defensive net: if anything above throws a type this method doesn't
            // already handle as a typed ProviderApiException, log it in full
            // (class + message, never the key) before rethrowing — nothing should
            // ever be able to swallow a failure here silently.
            Log::error('daisy.sync_catalog.exception', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function assertUsa(string $countryCode): void
    {
        if (strtoupper($countryCode) !== 'US') {
            throw new RuntimeException("Daisy only serves USA numbers, got country code [{$countryCode}].");
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonBody(string $body): array
    {
        $trimmed = trim($body);
        // Accept both '{' and '[' — an empty PHP-side catalog can legitimately
        // serialize as either an empty object or an empty array depending on the
        // provider's JSON encoder; only checking '{' silently dropped the '[' case.
        $isJson = str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[');

        return $isJson ? (json_decode($body, true) ?? []) : [];
    }
}
