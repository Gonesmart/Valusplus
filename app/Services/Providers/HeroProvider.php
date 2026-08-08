<?php

namespace App\Services\Providers;

use App\Contracts\SmsProviderInterface;
use App\Contracts\SupportsCatalogSync;
use App\DataTransferObjects\OrderStatusResult;
use App\DataTransferObjects\PurchasedNumber;
use App\Models\Setting;
use App\Services\Providers\Concerns\InteractsWithSmsActivateApi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use RuntimeException;

/**
 * Hero (official hero-sms.com) — https://hero-sms.com/stubs/handler_api.php. Classic
 * SMS-Activate query-string dialect, auth via `api_key` query param. LIVE key, no
 * sandbox — see the "Provider keys" guardrail in CLAUDE.md.
 *
 * NOTE: hero-sms.com/api/v1 is a DIFFERENT, newer REST API used for Hero's separate
 * email-activation product — not this endpoint, not used here (SMS only, per the
 * approved integration plan). Confirmed against the official docx, not the plan
 * doc's summary, which had this wrong.
 *
 * Multi-country (numeric country IDs). Purchases go through getNumberV2 rather than
 * the plain getNumber, because V2 is the only variant that reports real cost
 * (activationCost) — plain getNumber returns a bare ACCESS_NUMBER string with no
 * price signal at all. Done/cancel use dedicated finishActivation/cancelActivation
 * actions (HTTP 204), not the setStatus sentinel dialect Daisy uses.
 */
class HeroProvider implements SmsProviderInterface, SupportsCatalogSync
{
    use InteractsWithSmsActivateApi;

    private readonly string $baseUrl;

    private readonly string $key;

    public function __construct(?string $key = null, ?string $baseUrl = null)
    {
        // Key resolution: an explicit constructor arg wins (test seam), then the
        // admin-set encrypted key in Settings, then the .env/config fallback.
        $this->key = $key ?? (Setting::getSecret('hero_api_key') ?: (string) config('services.hero.key'));
        $this->baseUrl = $baseUrl ?? (string) config('services.hero.base_url');
    }

    public function getServices(): Collection
    {
        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'getServicesList');
        $body = $response->body();

        $this->assertNotSentinelError($body);
        $this->assertNotJsonError($body);

        $data = json_decode($body, true) ?? [];

        return collect($data['services'] ?? [])
            ->map(fn (array $service): array => [
                'code' => (string) $service['code'],
                'name' => (string) ($service['name'] ?? $service['code']),
            ]);
    }

    public function getCountries(): Collection
    {
        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'getCountries');
        $body = $response->body();

        $this->assertNotSentinelError($body);
        $this->assertNotJsonError($body);

        $data = json_decode($body, true) ?? [];

        return collect($data)
            ->map(fn (array $country): array => [
                'code' => (string) $country['id'],
                'name' => (string) ($country['eng'] ?? $country['id']),
            ]);
    }

    /**
     * CONFIRMED from a live getPrices?country=177 response (2026-07-23): the shape
     * is `{"<countryId>": {"<serviceCode>": {cost, count, physicalCount}, ...}}` —
     * the country ID is the OUTER key, wrapping the whole service-code map. This
     * replaces an earlier, wrong assumption (a single-element array-wrapped map)
     * inferred from the docs' truncated example, which silently dropped every real
     * row because `$data[0]` never matched anything in the real, object-keyed
     * response.
     */
    public function getPrice(string $countryCode, string $serviceCode): float
    {
        $prices = $this->pricesForCountry($countryCode, $serviceCode);

        return (float) ($prices[$serviceCode]['cost'] ?? 0);
    }

    /**
     * @return array<string, array{cost?: float, count?: int, physicalCount?: int}>
     */
    private function pricesForCountry(string $countryCode, ?string $serviceCode = null): array
    {
        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'getPrices', array_filter([
            'country' => $countryCode,
            'service' => $serviceCode,
        ]));
        $body = $response->body();

        // Previously missing here — Hero's BAD_KEY response is a JSON object
        // ({"title":"BAD_KEY","details":"Unauthorized"}), which decodes fine but
        // (under the old, wrong unwrap) produced an empty price map with no
        // indication anything failed. Now throws a typed, loggable
        // ProviderApiException instead of quietly contributing 0 rows.
        $this->assertNotSentinelError($body);
        $this->assertNotJsonError($body);

        $data = json_decode($body, true);

        if (! is_array($data)) {
            return [];
        }

        // We always pass an explicit `country`, so the response has exactly one
        // top-level key — the country ID we asked for. Falls back to the first
        // (only) entry if the key doesn't match verbatim, e.g. a leading-zero or
        // int/string mismatch some encoders introduce.
        return $data[$countryCode] ?? (reset($data) ?: []);
    }

    public function purchaseNumber(string $countryCode, string $serviceCode, array $options = []): PurchasedNumber
    {
        if (! isset($options['max_price'])) {
            throw new InvalidArgumentException('Hero requires max_price on every rent call.');
        }

        $params = array_filter([
            'service' => $serviceCode,
            'country' => $countryCode,
            'maxPrice' => $options['max_price'],
            'operator' => $options['operator'] ?? null,
            'fixedPrice' => $options['fixed_price'] ?? null,
            'phoneException' => $options['phone_exception'] ?? null,
        ], fn (mixed $value): bool => $value !== null);

        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'getNumberV2', $params);
        $body = trim($response->body());

        $this->assertNotSentinelError($body);
        $this->assertNotJsonError($body);

        $data = json_decode($body, true);

        if (! is_array($data) || ! isset($data['activationId'], $data['phoneNumber'])) {
            throw new RuntimeException("Unexpected Hero getNumberV2 response: [{$body}].");
        }

        // Take whichever of our own TTL ceiling and the provider's own
        // activationEndTime is sooner — never extend past the provider's
        // window, or we'd hold a number they've already released. Previously
        // this only fell back to our TTL when the provider returned NOTHING,
        // so a long provider expiry always won outright — confirmed live: a
        // production Hero order expired 200 minutes after creation instead
        // of our intended 20.
        $ourExpiry = Carbon::now()->addMinutes((int) config('providers.hero.rental_ttl_minutes', 20));
        $providerExpiry = isset($data['activationEndTime']) ? Carbon::parse($data['activationEndTime']) : null;

        return new PurchasedNumber(
            providerOrderId: (string) $data['activationId'],
            phoneNumber: (string) $data['phoneNumber'],
            cost: (float) ($data['activationCost'] ?? 0),
            expiresAt: $providerExpiry ? $providerExpiry->min($ourExpiry) : $ourExpiry,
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

    /**
     * Dedicated action per the official docs (HTTP 204, no body) — not the
     * setStatus?status=8 sentinel Daisy uses. Also accepts a legacy 200/ACCESS_CANCEL
     * text response defensively, in case of a classic-dialect fallback.
     */
    public function cancelOrder(string $providerOrderId): bool
    {
        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'cancelActivation', ['id' => $providerOrderId]);

        return $response->status() === 204 || trim($response->body()) === 'ACCESS_CANCEL';
    }

    /**
     * Hero documents status=3 ("request resending of SMS") via setStatus, returning
     * ACCESS_RETRY_GET — unlike Daisy, which has no resend concept at all.
     */
    public function resend(string $providerOrderId): bool
    {
        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'setStatus', [
            'id' => $providerOrderId,
            'status' => 3,
        ]);

        return trim($response->body()) === 'ACCESS_RETRY_GET';
    }

    public function getBalance(): float
    {
        $response = $this->requestSmsActivate($this->baseUrl, $this->key, 'getBalance');
        $body = trim($response->body());

        $this->assertNotSentinelError($body);
        $this->assertNotJsonError($body);

        if (! str_starts_with($body, 'ACCESS_BALANCE:')) {
            return 0.0;
        }

        return (float) substr($body, strlen('ACCESS_BALANCE:'));
    }

    /**
     * One getPrices call per country (not per service×country pair — bounded by the
     * country count, respects the rate limit), unwrapped via pricesForCountry()'s
     * confirmed real shape. Only imports rows with count > 0 — a 0-stock entry
     * isn't purchasable right now, so it's not worth a catalog row that would just
     * fail every rent.
     */
    public function syncCatalog(): Collection
    {
        $countries = $this->getCountries();
        $serviceNames = $this->getServices()->pluck('name', 'code');

        return $countries->flatMap(function (array $country) use ($serviceNames) {
            $prices = $this->pricesForCountry($country['code']);

            return collect($prices)
                ->filter(fn (array $entry): bool => (int) ($entry['count'] ?? 0) > 0)
                ->map(fn (array $entry, string $serviceCode): array => [
                    'provider_service_code' => $serviceCode,
                    'service_name' => $serviceNames[$serviceCode] ?? $serviceCode,
                    'provider_country_code' => $country['code'],
                    'country_name' => $country['name'],
                    'cost' => (float) ($entry['cost'] ?? 0),
                ])
                ->values();
        })->values();
    }
}
