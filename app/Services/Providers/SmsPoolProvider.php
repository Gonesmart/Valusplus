<?php

namespace App\Services\Providers;

use App\Contracts\SmsProviderInterface;
use App\Contracts\SupportsCatalogSync;
use App\DataTransferObjects\OrderStatusResult;
use App\DataTransferObjects\PurchasedNumber;
use App\Enums\OrderStatus;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SMSPool, https://api.smspool.net/. Auth is the `key` field on every
 * request (form data, not a header). LIVE key, no sandbox, see the
 * "Provider keys" guardrail in CLAUDE.md.
 */
class SmsPoolProvider implements SmsProviderInterface, SupportsCatalogSync
{
    private readonly string $baseUrl;

    private readonly string $key;

    public function __construct(?string $key = null, ?string $baseUrl = null)
    {
        // Key resolution: an explicit constructor arg wins (test seam), then the
        // admin-set encrypted key in Settings, then the .env/config fallback.
        $this->key = $key ?? (Setting::getSecret('smspool_api_key') ?: (string) config('services.smspool.key'));
        $this->baseUrl = rtrim($baseUrl ?? (string) config('services.smspool.base_url'), '/').'/';
    }

    public function getServices(): Collection
    {
        return collect($this->post('service/retrieve_all'))
            ->map(fn (array $service): array => [
                'code' => (string) $service['ID'],
                'name' => $service['name'],
            ]);
    }

    public function getCountries(): Collection
    {
        return collect($this->post('country/retrieve_all'))
            ->map(fn (array $country): array => [
                'code' => (string) $country['ID'],
                'name' => $country['name'],
            ]);
    }

    /**
     * NOTE: SMSPool's docs list a `request/price` endpoint but don't fully
     * specify its params/response in what we have on file. This assumes the
     * same `country`/`service` param names purchase/sms uses, verify against
     * the live docs before this is ever called for real.
     */
    public function getPrice(string $countryCode, string $serviceCode): float
    {
        $response = $this->post('request/price', [
            'country' => $countryCode,
            'service' => $serviceCode,
        ]);

        return (float) ($response['price'] ?? 0);
    }

    public function purchaseNumber(string $countryCode, string $serviceCode, array $options = []): PurchasedNumber
    {
        $response = $this->post('purchase/sms', array_filter([
            'country' => $countryCode,
            'service' => $serviceCode,
            'pool' => $options['pool'] ?? null,
            'areacode' => $options['areacode'] ?? null,
            'max_price' => $options['max_price'] ?? null,
            'quantity' => $options['quantity'] ?? null,
        ], fn (mixed $value): bool => $value !== null));

        if ((int) ($response['success'] ?? 0) !== 1) {
            throw new RuntimeException($response['message'] ?? 'SMSPool purchase failed.');
        }

        // Take whichever of our own TTL ceiling and the provider's own
        // expires_in is sooner, never extend past the provider's window, or
        // we'd hold a number they've already released.
        $providerExpiry = Carbon::now()->addSeconds((int) $response['expires_in']);
        $ourExpiry = Carbon::now()->addMinutes((int) config('providers.smspool.rental_ttl_minutes', 20));

        return new PurchasedNumber(
            providerOrderId: (string) $response['order_id'],
            phoneNumber: (string) $response['phonenumber'],
            cost: (float) $response['cost'],
            expiresAt: $providerExpiry->min($ourExpiry),
        );
    }

    /**
     * Uses sms/check (single-order lookup) to match this interface's
     * per-order contract. A future polling job that checks many pending
     * orders at once should call request/active in bulk instead, per
     * CLAUDE.md, that respects the rate limit far better than one
     * sms/check call per pending order.
     */
    public function checkStatus(string $providerOrderId): OrderStatusResult
    {
        $response = $this->post('sms/check', ['orderid' => $providerOrderId]);

        $status = match ((int) ($response['status'] ?? -1)) {
            1 => OrderStatus::Pending,
            3 => OrderStatus::Completed,
            6 => OrderStatus::Refunded,
            default => OrderStatus::Pending,
        };

        return new OrderStatusResult(
            status: $status,
            code: $response['sms'] ?? null,
            fullCode: $response['full_sms'] ?? null,
        );
    }

    public function cancelOrder(string $providerOrderId): bool
    {
        $response = $this->post('cancel/sms', ['orderid' => $providerOrderId]);

        return (int) ($response['success'] ?? 0) === 1;
    }

    public function resend(string $providerOrderId): bool
    {
        $response = $this->post('resend/sms', ['orderid' => $providerOrderId]);

        return (int) ($response['success'] ?? 0) === 1;
    }

    /**
     * SMSPool documents request/balance as a GET with the key on the query
     * string (a GET with a bad key returns 401, proving the endpoint reads it
     * there). A POST to it returned a body with NO `balance` field in
     * production, so the old code coerced the missing field to 0.0 and the
     * admin readiness check read that as an empty wallet, showing $0.00 for a
     * funded account and raising a false out-of-funds alert.
     *
     * So: GET it, and if no numeric balance field is present, THROW rather
     * than return 0.0. An unreadable balance must surface to the readiness
     * check as a "couldn't read" failure (which does NOT flag out-of-funds),
     * never as a silent $0.00. The raw body is logged in get() for diagnosis.
     * This reading is display/monitoring only, purchasing never consults it
     * (OrderService acts on real purchase responses), so a throw here can
     * never block a sale.
     */
    public function getBalance(): float
    {
        $response = $this->get('request/balance');

        $balance = $response['balance']
            ?? $response['data']['balance']
            ?? $response['current_balance']
            ?? null;

        if (! is_numeric($balance)) {
            throw new RuntimeException('SMSPool balance response had no numeric balance field.');
        }

        return (float) $balance;
    }

    /**
     * POST /sms/all_stock with no country/service/pool filter returns the
     * ENTIRE catalog in one call, {service, service_name, country,
     * country_name, pool, stock, price} rows. Deliberately NOT /request/pricing
     *, that endpoint's documented example has no `stock` field at all, so a
     * 0-stock row couldn't be filtered from it; /sms/all_stock is a strict
     * superset of the same shape plus `stock`, one call, no extra round trip.
     *
     * CONFIRMED via a real response (the docs' example implied a flat array,
     * which was wrong): the API double-nests, [[{row},{row},...}]], one outer
     * element wrapping the actual flat row array. Unwrapped defensively below
     * rather than assumed, so a flat response (if the API ever returns one)
     * still works unchanged.
     *
     * Only imports rows with stock > 0, same discipline as Daisy/Hero/Get A
     * Text's count/stock > 0 filter. Multiple pools can price the same
     * (service, country) pair differently; keeps the cheapest pool's price per
     * pair, since purchaseNumber() doesn't require a specific pool and SMSPool
     * auto-selects when one isn't given.
     */
    public function syncCatalog(): Collection
    {
        $rows = $this->post('sms/all_stock');

        // Defensive unwrap: if the first element is itself an array of rows
        // (no service/country/price keys of its own), descend one level; if
        // the first element already looks like a row, use $rows as-is.
        $first = $rows[0] ?? null;
        if (is_array($first) && ! isset($first['service'], $first['country'], $first['price'])) {
            $rows = $first;
        }

        return collect($rows)
            ->filter(fn ($row): bool => is_array($row) && isset($row['service'], $row['country'], $row['price'])
                && (int) ($row['stock'] ?? 0) > 0)
            ->groupBy(fn (array $row): string => $row['service'].':'.$row['country'])
            ->map(fn (Collection $group): array => $group->sortBy(fn (array $row) => (float) $row['price'])->first())
            ->map(fn (array $row): array => [
                'provider_service_code' => (string) $row['service'],
                'service_name' => (string) ($row['service_name'] ?? $row['service']),
                'provider_country_code' => (string) $row['country'],
                'country_name' => (string) ($row['country_name'] ?? $row['country']),
                'cost' => (float) $row['price'],
            ])
            ->values();
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function post(string $endpoint, array $params = []): array
    {
        $response = Http::asForm()->post(
            $this->baseUrl.$endpoint,
            array_merge(['key' => $this->key], $params),
        );

        Log::info('smspool.request', [
            'endpoint' => $endpoint,
            'method' => 'POST',
            'params' => $params,
            'key_length' => strlen($this->key),
            'status' => $response->status(),
            'body_preview' => Str::limit($response->body(), 500),
        ]);

        return $response->json() ?? [];
    }

    /**
     * GET counterpart to post(), for the few SMSPool endpoints documented as
     * GET (request/balance). The key rides on the query string, where those
     * endpoints expect it.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function get(string $endpoint, array $params = []): array
    {
        $response = Http::get(
            $this->baseUrl.$endpoint,
            array_merge(['key' => $this->key], $params),
        );

        Log::info('smspool.request', [
            'endpoint' => $endpoint,
            'method' => 'GET',
            'params' => array_keys($params),
            'key_length' => strlen($this->key),
            'status' => $response->status(),
            'body_preview' => Str::limit($response->body(), 500),
        ]);

        return $response->json() ?? [];
    }
}
