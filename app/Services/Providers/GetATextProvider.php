<?php

namespace App\Services\Providers;

use App\Contracts\SmsProviderInterface;
use App\Contracts\SupportsCatalogSync;
use App\DataTransferObjects\OrderStatusResult;
use App\DataTransferObjects\PurchasedNumber;
use App\Enums\OrderStatus;
use App\Models\Setting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Get A Text, https://getatext.com/api/v1/. Auth is an `Auth: KEY` header.
 * LIVE key, no sandbox, see the "Provider keys" guardrail in CLAUDE.md.
 *
 * Get A Text only ever rents USA numbers (CLAUDE.md decision 4), there is no
 * country selection in its API, so every method here either ignores the
 * country argument or asserts it's "US".
 */
class GetATextProvider implements SmsProviderInterface, SupportsCatalogSync
{
    private readonly string $baseUrl;

    private readonly string $key;

    public function __construct(?string $key = null, ?string $baseUrl = null)
    {
        // Key resolution: an explicit constructor arg wins (test seam), then the
        // admin-set encrypted key in Settings, then the .env/config fallback.
        $this->key = $key ?? (Setting::getSecret('getatext_api_key') ?: (string) config('services.getatext.key'));
        $this->baseUrl = rtrim($baseUrl ?? (string) config('services.getatext.base_url'), '/').'/';
    }

    public function getServices(): Collection
    {
        return $this->pricesInfoRows()
            ->map(fn (array $service): array => [
                'code' => (string) $service['api_name'],
                'name' => (string) ($service['service_name'] ?? $service['api_name']),
            ])
            ->values();
    }

    public function getCountries(): Collection
    {
        return collect([
            ['code' => 'US', 'name' => 'United States'],
        ]);
    }

    public function getPrice(string $countryCode, string $serviceCode): float
    {
        $this->assertUsa($countryCode);

        $service = $this->pricesInfoRows()->first(fn (array $item) => $item['api_name'] === $serviceCode);

        return (float) ($service['price'] ?? 0);
    }

    /**
     * CONFIRMED against a real live response: GET /prices-info wraps the row
     * array under a `prices` key, alongside `status`/`errors`, * {"status":"success","errors":null,"prices":[...]}. Row field names
     * (`api_name`/`service_name`/`price`/`stock`) were already correct; the
     * bug was purely the top-level envelope key (the earlier guess checked a
     * bare array / `services` / `data`, none of which matched, found via
     * providers:check reporting "Auth OK, 0 services"). Still warns if
     * `prices` is missing/empty, a genuinely empty catalog looks identical
     * to a still-wrong shape assumption, and the warning is the fastest way
     * to tell the two apart.
     *
     * @return Collection<int, array{api_name: string, service_name?: string, price?: mixed, stock?: mixed}>
     */
    private function pricesInfoRows(): Collection
    {
        $response = $this->get('prices-info');

        $rows = collect($response['prices'] ?? null)
            ->filter(fn ($item): bool => is_array($item) && isset($item['api_name']));

        if ($rows->isNotEmpty()) {
            return $rows->values();
        }

        Log::warning('getatext.prices_info_empty', [
            'response_keys' => is_array($response) ? array_keys($response) : null,
        ]);

        return collect();
    }

    /**
     * USA-only (single country, like Daisy), one prices-info call maps every
     * row onto 'US'. Only imports rows with stock > 0, same discipline as
     * Daisy/Hero's count > 0 filter, a 0-stock service isn't purchasable.
     */
    public function syncCatalog(): Collection
    {
        return $this->pricesInfoRows()
            ->filter(fn (array $row): bool => (int) ($row['stock'] ?? 0) > 0)
            ->map(fn (array $row): array => [
                'provider_service_code' => (string) $row['api_name'],
                'service_name' => (string) ($row['service_name'] ?? $row['api_name']),
                'provider_country_code' => 'US',
                'country_name' => 'United States',
                'cost' => (float) ($row['price'] ?? 0),
            ])
            ->values();
    }

    public function purchaseNumber(string $countryCode, string $serviceCode, array $options = []): PurchasedNumber
    {
        $this->assertUsa($countryCode);

        $response = $this->post('rent-a-number', array_filter([
            'service' => $serviceCode,
            'max_price' => $options['max_price'] ?? null,
            'carrier' => $options['carrier'] ?? null,
            'keep_carrier' => $options['keep_carrier'] ?? null,
            'lock_area_code' => $options['lock_area_code'] ?? null,
            'area_codes' => $options['area_codes'] ?? null,
        ], fn (mixed $value): bool => $value !== null));

        if (($response['status'] ?? null) !== 'success') {
            throw new RuntimeException($response['errors'] ?? $response['message'] ?? 'Get A Text rental failed.');
        }

        // Take whichever of our own TTL ceiling and the provider's own
        // end_time is sooner, never extend past the provider's window, or
        // we'd hold a number they've already released.
        $ourExpiry = Carbon::now()->addMinutes((int) config('providers.getatext.rental_ttl_minutes', 20));

        // A number we JUST rented cannot already be expired. If end_time is
        // missing, unparseable, or resolves to a time that is not in the
        // future (a bad format or timezone), we must NOT let it stand, an
        // expires_at in the past makes the very first status poll treat the
        // order as expired and refund + release it seconds after purchase,
        // which is exactly the "GetAText auto-cancels every order" symptom.
        // In that case fall back to our own TTL instead.
        $providerExpiry = null;
        try {
            $end = $response['end_time'] ?? null;
            $parsed = $end !== null ? Carbon::parse($end) : null;
            if ($parsed !== null && $parsed->isFuture()) {
                $providerExpiry = $parsed;
            } elseif ($parsed !== null) {
                Log::warning('getatext.end_time_not_in_future', [
                    'provider_order_id' => $response['id'] ?? null,
                    'end_time' => $end,
                    'parsed' => $parsed->toIso8601String(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('getatext.end_time_unparseable', [
                'provider_order_id' => $response['id'] ?? null,
                'end_time' => $response['end_time'] ?? null,
                'message' => $e->getMessage(),
            ]);
        }

        return new PurchasedNumber(
            providerOrderId: (string) $response['id'],
            phoneNumber: (string) $response['number'],
            cost: (float) $response['price'],
            expiresAt: $providerExpiry ? $providerExpiry->min($ourExpiry) : $ourExpiry,
        );
    }

    public function checkStatus(string $providerOrderId): OrderStatusResult
    {
        $response = $this->post('rental-status', ['id' => $providerOrderId]);

        $status = match (true) {
            ! empty($response['code']) => OrderStatus::Completed,
            ($response['status'] ?? null) === 'cancelled' => OrderStatus::Cancelled,
            ($response['status'] ?? null) === 'expired' => OrderStatus::Expired,
            default => OrderStatus::Pending,
        };

        // A poll that turns an order terminal (cancelled/expired) is the thing
        // to investigate when "GetAText auto-cancels" is reported: capture the
        // exact status GetAText returned and the full body, so the cause is
        // visible without waiting to reproduce it.
        if (in_array($status, [OrderStatus::Cancelled, OrderStatus::Expired], true)) {
            Log::warning('getatext.poll_reported_terminal', [
                'provider_order_id' => $providerOrderId,
                'reported_status' => $response['status'] ?? null,
                'body' => $response,
            ]);
        }

        return new OrderStatusResult(
            status: $status,
            code: $response['code'] ?? null,
            // Get A Text doesn't distinguish a short vs. full code the way SMSPool does.
            fullCode: $response['code'] ?? null,
        );
    }

    public function cancelOrder(string $providerOrderId): bool
    {
        $response = $this->post('cancel-rental', ['id' => $providerOrderId]);

        return ($response['status'] ?? null) === 'cancelled';
    }

    /**
     * Get A Text has no resend-SMS endpoint (its `re-rent` renews the rental
     * for a new charge, it doesn't resend a code), unsupported by design.
     */
    public function resend(string $providerOrderId): bool
    {
        return false;
    }

    /**
     * NOTE: GET /balance's exact response field isn't confirmed in what we
     * have on file, assumes `balance`. Verify before relying on this.
     */
    public function getBalance(): float
    {
        $response = $this->get('balance');

        return (float) ($response['balance'] ?? 0);
    }

    private function assertUsa(string $countryCode): void
    {
        if (strtoupper($countryCode) !== 'US') {
            throw new RuntimeException("Get A Text only serves USA numbers, got country code [{$countryCode}].");
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $endpoint, array $query = []): array
    {
        $response = Http::withHeaders(['Auth' => $this->key])
            ->get($this->baseUrl.$endpoint, $query);

        $this->logRequest('GET', $endpoint, $query, $response);

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function post(string $endpoint, array $params = []): array
    {
        $response = Http::withHeaders(['Auth' => $this->key])
            ->post($this->baseUrl.$endpoint, $params);

        $this->logRequest('POST', $endpoint, $params, $response);

        return $response->json() ?? [];
    }

    /**
     * Every call is logged, method, endpoint, params (never the Auth header
     * value), status, and a truncated raw body. Added after providers:check
     * reported "Auth OK, 0 services", getBalance() succeeding but getServices()
     * returning nothing, with no prior visibility into what prices-info actually
     * sends back. key_length (never the key itself) helps rule a stored-key issue
     * in/out without ever logging a secret.
     *
     * @param  array<string, mixed>  $params
     */
    private function logRequest(string $method, string $endpoint, array $params, Response $response): void
    {
        Log::info('getatext.request', [
            'method' => $method,
            'endpoint' => $endpoint,
            'params' => $params,
            'key_length' => strlen($this->key),
            'status' => $response->status(),
            'body_preview' => Str::limit($response->body(), 800),
        ]);
    }
}
