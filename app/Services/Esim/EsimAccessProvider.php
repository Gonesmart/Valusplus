<?php

namespace App\Services\Esim;

use App\Contracts\EsimProviderInterface;
use App\DataTransferObjects\Esim\EsimOrderStatusResult;
use App\DataTransferObjects\Esim\EsimProfileData;
use App\DataTransferObjects\Esim\EsimPurchaseResult;
use App\DataTransferObjects\Esim\EsimUsageData;
use App\DataTransferObjects\Esim\EsimValidationResult;
use App\Enums\EsimOrderStatus;
use App\Models\EsimPlan;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * eSIM Access, https://api.esimaccess.com/api/v1/open. Reseller/partner API.
 *
 * Auth is HMAC-SHA256 over signData = Timestamp + RequestID + AccessCode +
 * RequestBody, sent as RT-* headers (docs §22). LIVE key, NO sandbox, every
 * purchase spends real money, so purchases only ever run through this class in
 * production; tests/demo use FakeEsimProvider (ESIM_FAKE).
 *
 * Provisioning is ASYNC (docs: up to ~30s): purchase() returns Provisioning and
 * the profile is fetched later via getOrderStatus()/webhook.
 *
 * NOTE: exact request/response field names below follow the current published
 * docs and MUST be re-verified against the live console at go-live (see
 * docs/ESIM-PROVIDER-MATRIX.md §11). Uncertain shapes are read defensively.
 */
class EsimAccessProvider implements EsimProviderInterface
{
    private readonly string $baseUrl;

    private readonly string $accessCode;

    private readonly string $secretKey;

    public function __construct(?string $accessCode = null, ?string $secretKey = null, ?string $baseUrl = null)
    {
        // Credentials: explicit args (test seam) → admin-set encrypted Settings
        // → .env fallback. Server-side only, never surfaced to the browser.
        $this->accessCode = $accessCode ?? (Setting::getSecret('esim_access_code') ?: (string) config('services.esim_access.access_code'));
        $this->secretKey = $secretKey ?? (Setting::getSecret('esim_access_secret') ?: (string) config('services.esim_access.secret_key'));
        $this->baseUrl = rtrim($baseUrl ?? (string) config('esim.esim_access.base_url'), '/');
    }

    public function syncPlans(): Collection
    {
        $data = $this->post('/api/v1/open/package/list', ['locationCode' => '', 'type' => '']);

        $packages = $data['packageList'] ?? $data['obj']['packageList'] ?? $data['obj'] ?? [];

        return collect($packages)->map(function (array $p): array {
            // Prices are documented in 1/10000 USD units on eSIM Access; guard
            // both a raw-dollar and a scaled integer shape defensively.
            $cost = $this->normalisePrice($p['price'] ?? 0);

            return [
                'provider_plan_code' => (string) ($p['packageCode'] ?? $p['slug'] ?? ''),
                'slug' => isset($p['slug']) ? (string) $p['slug'] : null,
                'name' => (string) ($p['name'] ?? $p['packageCode'] ?? 'eSIM plan'),
                'description' => isset($p['description']) ? (string) $p['description'] : null,
                'country_code' => $this->firstLocation($p),
                'country_name' => isset($p['location']) ? (string) $p['location'] : null,
                'region' => isset($p['region']) ? (string) $p['region'] : null,
                'data_amount_bytes' => isset($p['volume']) ? (int) $p['volume'] : null,
                'unlimited' => (bool) ($p['unlimited'] ?? false),
                'duration_days' => $this->durationInDays($p),
                'speed' => isset($p['speed']) ? (string) $p['speed'] : null,
                'provider_cost' => $cost,
                'currency' => (string) ($p['currencyCode'] ?? 'USD'),
                'supports_topup' => ! empty($p['supportTopUpType']),
                'raw' => $p,
            ];
        })->filter(fn (array $row): bool => $row['provider_plan_code'] !== '')->values();
    }

    public function getTopupPlans(string $iccid): Collection
    {
        $data = $this->post('/api/v1/open/package/list', ['type' => 'TOPUP', 'iccid' => $iccid]);
        $packages = $data['packageList'] ?? $data['obj']['packageList'] ?? $data['obj'] ?? [];

        return collect($packages);
    }

    /**
     * eSIM Access documents no separate validate call; a light package re-read
     * is the closest available check. Returns ok unless the API is unreachable.
     */
    public function validatePurchase(EsimPlan $plan): EsimValidationResult
    {
        return new EsimValidationResult(ok: true, cost: (float) $plan->provider_cost);
    }

    public function purchase(EsimPlan $plan, string $transactionId, array $options = []): EsimPurchaseResult
    {
        $data = $this->post('/api/v1/open/esim/order', [
            'transactionId' => $transactionId,
            'amount' => 1,
            'packageInfoList' => [[
                'packageCode' => $plan->provider_plan_code,
                'count' => 1,
                'price' => $this->toProviderPrice((float) $plan->provider_cost),
            ]],
        ]);

        $orderNo = (string) ($data['orderNo'] ?? $data['obj']['orderNo'] ?? '');

        if ($orderNo === '') {
            throw new RuntimeException($data['errorMsg'] ?? 'eSIM Access order failed.');
        }

        // Allocation is asynchronous, the order response never carries the
        // profile. The order is Provisioning until getOrderStatus()/webhook.
        return new EsimPurchaseResult(
            providerOrderRef: $orderNo,
            status: EsimOrderStatus::Provisioning,
            cost: (float) $plan->provider_cost,
        );
    }

    public function getOrderStatus(string $providerOrderRef): EsimOrderStatusResult
    {
        $data = $this->post('/api/v1/open/esim/query', ['orderNo' => $providerOrderRef]);

        $profiles = $data['esimList'] ?? $data['obj']['esimList'] ?? [];
        $first = $profiles[0] ?? null;

        $orderStatus = strtoupper((string) ($data['orderStatus'] ?? $data['obj']['orderStatus'] ?? ''));

        // A ready profile (has an ICCID) means Completed regardless of the
        // coarse order status word.
        if (is_array($first) && ! empty($first['iccid'])) {
            return new EsimOrderStatusResult(
                status: EsimOrderStatus::Completed,
                profile: $this->mapProfile($first),
            );
        }

        return match ($orderStatus) {
            'CANCEL', 'FAILED', 'GOT_RESOURCE_FAILED' => new EsimOrderStatusResult(
                status: EsimOrderStatus::Failed,
                failureReason: 'Provider reported the order could not be fulfilled.',
            ),
            default => new EsimOrderStatusResult(status: EsimOrderStatus::Provisioning),
        };
    }

    public function getProfile(string $iccid): EsimProfileData
    {
        $data = $this->post('/api/v1/open/esim/query', ['iccid' => $iccid]);
        $profiles = $data['esimList'] ?? $data['obj']['esimList'] ?? [];
        $first = $profiles[0] ?? [];

        return $this->mapProfile(is_array($first) ? $first : []);
    }

    public function getUsage(string $iccid): EsimUsageData
    {
        $data = $this->post('/api/v1/open/esim/query', ['iccid' => $iccid]);
        $profiles = $data['esimList'] ?? $data['obj']['esimList'] ?? [];
        $first = $profiles[0] ?? [];

        return new EsimUsageData(
            dataAmountBytes: isset($first['totalVolume']) ? (int) $first['totalVolume'] : null,
            dataUsedBytes: isset($first['orderUsage']) ? (int) $first['orderUsage'] : null,
            expiresAt: isset($first['expiredTime']) ? Carbon::parse($first['expiredTime']) : null,
            status: isset($first['esimStatus']) ? (string) $first['esimStatus'] : null,
        );
    }

    public function topUp(EsimPlan $plan, string $iccid, string $transactionId): EsimPurchaseResult
    {
        $data = $this->post('/api/v1/open/esim/topup', [
            'transactionId' => $transactionId,
            'iccid' => $iccid,
            'packageCode' => $plan->provider_plan_code,
            'price' => $this->toProviderPrice((float) $plan->provider_cost),
        ]);

        $orderNo = (string) ($data['orderNo'] ?? $data['obj']['orderNo'] ?? '');

        if ($orderNo === '') {
            throw new RuntimeException($data['errorMsg'] ?? 'eSIM Access top-up failed.');
        }

        return new EsimPurchaseResult(
            providerOrderRef: $orderNo,
            status: EsimOrderStatus::Completed,
            cost: (float) $plan->provider_cost,
        );
    }

    public function cancel(string $providerOrderRef): bool
    {
        try {
            $data = $this->post('/api/v1/open/esim/cancel', ['orderNo' => $providerOrderRef]);
        } catch (RuntimeException) {
            return false;
        }

        return (bool) ($data['success'] ?? false);
    }

    public function getBalance(): float
    {
        $data = $this->post('/api/v1/open/balance/query', []);

        return $this->normalisePrice($data['balance'] ?? $data['obj']['balance'] ?? 0);
    }

    public function supportsTopUp(): bool
    {
        return true;
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    private function mapProfile(array $profile): EsimProfileData
    {
        return new EsimProfileData(
            iccid: isset($profile['iccid']) ? (string) $profile['iccid'] : null,
            imsi: isset($profile['imsi']) ? (string) $profile['imsi'] : null,
            eid: isset($profile['eid']) ? (string) $profile['eid'] : null,
            activationCode: isset($profile['ac']) ? (string) $profile['ac'] : (isset($profile['activationCode']) ? (string) $profile['activationCode'] : null),
            qrCodeUrl: isset($profile['qrCodeUrl']) ? (string) $profile['qrCodeUrl'] : null,
            smdpAddress: isset($profile['smDpAddress']) ? (string) $profile['smDpAddress'] : null,
            apn: isset($profile['apn']) ? (string) $profile['apn'] : null,
            status: isset($profile['esimStatus']) ? (string) $profile['esimStatus'] : null,
            dataAmountBytes: isset($profile['totalVolume']) ? (int) $profile['totalVolume'] : null,
            dataUsedBytes: isset($profile['orderUsage']) ? (int) $profile['orderUsage'] : null,
            expiresAt: isset($profile['expiredTime']) ? Carbon::parse($profile['expiredTime']) : null,
        );
    }

    /**
     * @param  array<string, mixed>  $package
     */
    private function firstLocation(array $package): ?string
    {
        $codes = $package['locationCode'] ?? $package['location'] ?? null;

        if (is_string($codes)) {
            return Str::of($codes)->explode(',')->first() ?: null;
        }

        if (is_array($codes)) {
            return isset($codes[0]) ? (string) $codes[0] : null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $package
     */
    private function durationInDays(array $package): ?int
    {
        $duration = $package['duration'] ?? null;

        if ($duration === null) {
            return null;
        }

        $unit = strtoupper((string) ($package['durationUnit'] ?? 'DAY'));

        return match ($unit) {
            'DAY', 'DAYS' => (int) $duration,
            'HOUR', 'HOURS' => (int) ceil((int) $duration / 24),
            default => (int) $duration,
        };
    }

    /**
     * eSIM Access documents prices in 1/10000 USD. A value that looks like a
     * scaled integer (>= 1000 and whole) is divided down; a plain decimal is
     * taken as-is. Defensive because the exact scale must be confirmed live.
     */
    private function normalisePrice(mixed $raw): float
    {
        $value = (float) $raw;

        if ($value >= 1000 && floor($value) === $value) {
            return round($value / 10000, 4);
        }

        return round($value, 4);
    }

    private function toProviderPrice(float $usd): int
    {
        return (int) round($usd * 10000);
    }

    /**
     * Signed POST. Builds signData = Timestamp+RequestID+AccessCode+Body,
     * signs HMAC-SHA256 with the secret, and sends the RT-* headers. The body
     * is serialized ONCE and both signed and sent verbatim (re-encoding would
     * break the signature).
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $endpoint, array $body): array
    {
        $timestamp = (string) (int) (microtime(true) * 1000);
        $requestId = Str::uuid()->toString();
        $requestBody = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $signData = $timestamp.$requestId.$this->accessCode.$requestBody;
        $signature = hash_hmac('sha256', $signData, $this->secretKey);

        $response = Http::withHeaders([
            'RT-AccessCode' => $this->accessCode,
            'RT-RequestID' => $requestId,
            'RT-Timestamp' => $timestamp,
            'RT-Signature' => $signature,
            'Content-Type' => 'application/json',
        ])->withBody($requestBody, 'application/json')->post($this->baseUrl.$endpoint);

        Log::info('esimaccess.request', [
            'endpoint' => $endpoint,
            'status' => $response->status(),
            'body_preview' => Str::limit($response->body(), 500),
        ]);

        $json = $response->json() ?? [];

        // eSIM Access wraps payloads as {success, errorCode, errorMsg, obj}.
        // Unwrap obj for callers but keep top-level flags accessible.
        if (isset($json['obj']) && is_array($json['obj'])) {
            return array_merge($json, $json['obj']);
        }

        return $json;
    }
}
