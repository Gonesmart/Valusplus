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
 * eSIM Go, https://api.esim-go.com/v2.5/. Wholesale/brand-direct API. Auth is a
 * static X-API-Key header (docs). Ordering is validate-then-transact: a
 * `type=validate` order pre-checks price/availability without charging, then a
 * `type=transaction` order with `assign=true` buys a bundle and auto-assigns it
 * to a freshly created eSIM. Installation data (ICCID / Matching ID / SM-DP+ /
 * QR / direct-install URL) comes from /esims/assignments.
 *
 * NOTE: exact field names/units below follow the current published v2.5 docs
 * and MUST be re-verified live (see docs/ESIM-PROVIDER-MATRIX.md §11). Reads are
 * defensive. Catalogue `dataAmount` is treated as MB (documented) → bytes.
 */
class EsimGoProvider implements EsimProviderInterface
{
    private const UNLIMITED_SENTINEL = -1;

    private readonly string $baseUrl;

    private readonly string $apiKey;

    public function __construct(?string $apiKey = null, ?string $baseUrl = null)
    {
        $this->apiKey = $apiKey ?? (Setting::getSecret('esim_go_api_key') ?: (string) config('services.esim_go.api_key'));
        $this->baseUrl = rtrim($baseUrl ?? (string) config('esim.esim_go.base_url'), '/').'/';
    }

    public function syncPlans(): Collection
    {
        $data = $this->get('catalogue', ['perPage' => 500]);
        $bundles = $data['bundles'] ?? $data['data'] ?? [];

        return collect($bundles)->map(function (array $b): array {
            $dataAmount = $b['dataAmount'] ?? null;
            $unlimited = $dataAmount !== null && (int) $dataAmount === self::UNLIMITED_SENTINEL;

            return [
                'provider_plan_code' => (string) ($b['name'] ?? ''),
                'slug' => isset($b['name']) ? Str::slug((string) $b['name']) : null,
                'name' => (string) ($b['description'] ?? $b['name'] ?? 'eSIM bundle'),
                'description' => isset($b['description']) ? (string) $b['description'] : null,
                'country_code' => $this->firstCountry($b),
                'country_name' => $this->firstCountryName($b),
                'region' => isset($b['region']) ? (string) $b['region'] : null,
                'data_amount_bytes' => ($unlimited || $dataAmount === null) ? null : (int) $dataAmount * 1_000_000,
                'unlimited' => $unlimited,
                'duration_days' => isset($b['duration']) ? (int) $b['duration'] : null,
                'speed' => isset($b['speed']) ? (is_array($b['speed']) ? implode('/', $b['speed']) : (string) $b['speed']) : null,
                'provider_cost' => round((float) ($b['price'] ?? 0), 4),
                'currency' => (string) ($b['currency'] ?? 'USD'),
                'supports_topup' => true, // eSIM Go supports applying more bundles to an eSIM
                'raw' => $b,
            ];
        })->filter(fn (array $row): bool => $row['provider_plan_code'] !== '')->values();
    }

    public function getTopupPlans(string $iccid): Collection
    {
        $data = $this->get("esims/{$iccid}/compatibleBundle");

        return collect($data['bundles'] ?? $data['data'] ?? []);
    }

    /**
     * eSIM Go's documented validate mode: a type=validate order returns the
     * price/validity without charging.
     */
    public function validatePurchase(EsimPlan $plan): EsimValidationResult
    {
        try {
            $data = $this->post('orders', [
                'type' => 'validate',
                'order' => [[
                    'type' => 'bundle',
                    'quantity' => 1,
                    'item' => $plan->provider_plan_code,
                ]],
            ]);
        } catch (RuntimeException $e) {
            return new EsimValidationResult(ok: false, message: $e->getMessage());
        }

        $valid = (bool) ($data['valid'] ?? true);
        $total = isset($data['total']) ? (float) $data['total'] : (float) $plan->provider_cost;

        return new EsimValidationResult(ok: $valid, cost: $total);
    }

    public function purchase(EsimPlan $plan, string $transactionId, array $options = []): EsimPurchaseResult
    {
        $data = $this->post('orders', [
            'type' => 'transaction',
            'assign' => true,
            // Our idempotency anchor, echoed on the order for reconciliation.
            'reference' => $transactionId,
            'order' => [[
                'type' => 'bundle',
                'quantity' => 1,
                'item' => $plan->provider_plan_code,
            ]],
        ]);

        $orderRef = (string) ($data['orderReference'] ?? $data['order'][0]['orderReference'] ?? $transactionId);
        $iccid = $this->firstIccid($data);

        if ($iccid === null) {
            // Order accepted but no eSIM assigned yet, treat as provisioning;
            // getOrderStatus() will fetch the assignment.
            return new EsimPurchaseResult(
                providerOrderRef: $orderRef,
                status: EsimOrderStatus::Provisioning,
                cost: (float) $plan->provider_cost,
            );
        }

        return new EsimPurchaseResult(
            providerOrderRef: $orderRef,
            status: EsimOrderStatus::Completed,
            profile: $this->fetchAssignment($iccid),
            cost: (float) $plan->provider_cost,
        );
    }

    public function getOrderStatus(string $providerOrderRef): EsimOrderStatusResult
    {
        $data = $this->get('orders/'.$providerOrderRef);

        $status = strtolower((string) ($data['status'] ?? ''));
        $iccid = $this->firstIccid($data);

        if ($iccid !== null) {
            return new EsimOrderStatusResult(
                status: EsimOrderStatus::Completed,
                profile: $this->fetchAssignment($iccid),
            );
        }

        return match ($status) {
            'failed', 'cancelled', 'refunded' => new EsimOrderStatusResult(
                status: EsimOrderStatus::Failed,
                failureReason: 'Provider reported the order failed.',
            ),
            default => new EsimOrderStatusResult(status: EsimOrderStatus::Provisioning),
        };
    }

    public function getProfile(string $iccid): EsimProfileData
    {
        return $this->fetchAssignment($iccid);
    }

    public function getUsage(string $iccid): EsimUsageData
    {
        $data = $this->get("esims/{$iccid}");
        $bundle = $data['bundles'][0] ?? $data;

        return new EsimUsageData(
            dataAmountBytes: isset($bundle['initialQuantity']) ? (int) $bundle['initialQuantity'] : null,
            dataUsedBytes: isset($bundle['remainingQuantity']) && isset($bundle['initialQuantity'])
                ? max(0, (int) $bundle['initialQuantity'] - (int) $bundle['remainingQuantity'])
                : null,
            expiresAt: isset($bundle['endDate']) ? Carbon::parse($bundle['endDate']) : null,
            status: isset($bundle['state']) ? (string) $bundle['state'] : null,
        );
    }

    public function topUp(EsimPlan $plan, string $iccid, string $transactionId): EsimPurchaseResult
    {
        $data = $this->post('esims/apply', [
            'reference' => $transactionId,
            'iccid' => $iccid,
            'name' => $plan->provider_plan_code,
        ]);

        $orderRef = (string) ($data['orderReference'] ?? $transactionId);

        return new EsimPurchaseResult(
            providerOrderRef: $orderRef,
            status: EsimOrderStatus::Completed,
            profile: $this->fetchAssignment($iccid),
            cost: (float) $plan->provider_cost,
        );
    }

    public function cancel(string $providerOrderRef): bool
    {
        // eSIM Go refunds an UNUSED bundle to inventory; an assigned/used
        // bundle is not cancellable. Best-effort, false if it refuses.
        try {
            $data = $this->post('inventory/refund', ['orderReference' => $providerOrderRef]);
        } catch (RuntimeException) {
            return false;
        }

        return (bool) ($data['success'] ?? ($data['refunded'] ?? false));
    }

    public function getBalance(): float
    {
        $data = $this->get('organisation');

        return round((float) ($data['balance'] ?? $data['organisation']['balance'] ?? 0), 4);
    }

    public function supportsTopUp(): bool
    {
        return true;
    }

    private function fetchAssignment(string $iccid): EsimProfileData
    {
        try {
            $data = $this->get('esims/assignments', ['iccid' => $iccid]);
        } catch (RuntimeException) {
            return new EsimProfileData(iccid: $iccid);
        }

        $a = $data['assignments'][0] ?? $data;

        return new EsimProfileData(
            iccid: (string) ($a['iccid'] ?? $iccid),
            activationCode: isset($a['matchingId']) ? (string) $a['matchingId'] : null,
            qrCodeUrl: isset($a['qrCode']) ? (string) $a['qrCode'] : (isset($a['appleInstallUrl']) ? (string) $a['appleInstallUrl'] : null),
            smdpAddress: isset($a['smdpAddress']) ? (string) $a['smdpAddress'] : null,
            status: isset($a['state']) ? (string) $a['state'] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function firstIccid(array $data): ?string
    {
        $candidates = [
            $data['esims'][0]['iccid'] ?? null,
            $data['order'][0]['esims'][0]['iccid'] ?? null,
            $data['iccid'] ?? null,
        ];

        foreach ($candidates as $iccid) {
            if (! empty($iccid)) {
                return (string) $iccid;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $bundle
     */
    private function firstCountry(array $bundle): ?string
    {
        $countries = $bundle['countries'] ?? null;

        if (! is_array($countries) || ! isset($countries[0])) {
            return null;
        }

        $c = $countries[0];
        $iso = is_array($c) ? (string) ($c['iso'] ?? '') : (string) $c;

        // eSIM Go reuses the `iso` field for REGION names on regional bundles
        // (e.g. "Caribbean"), which are not ISO country codes and overflow the
        // country_code column. Keep only a real 2-3 letter code; a region is
        // captured in country_name/region instead.
        return preg_match('/^[A-Za-z]{2,3}$/', $iso) ? strtoupper($iso) : null;
    }

    /**
     * @param  array<string, mixed>  $bundle
     */
    private function firstCountryName(array $bundle): ?string
    {
        $countries = $bundle['countries'] ?? null;

        if (is_array($countries) && isset($countries[0]) && is_array($countries[0])) {
            return isset($countries[0]['name']) ? (string) $countries[0]['name'] : null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $endpoint, array $query = []): array
    {
        $response = Http::withHeaders(['X-API-Key' => $this->apiKey])
            ->get($this->baseUrl.$endpoint, $query);

        $this->log('GET', $endpoint, $response->status(), $response->body());

        if ($response->failed()) {
            throw new RuntimeException("eSIM Go GET {$endpoint} failed: HTTP {$response->status()}");
        }

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $endpoint, array $body): array
    {
        $response = Http::withHeaders(['X-API-Key' => $this->apiKey])
            ->asJson()->post($this->baseUrl.$endpoint, $body);

        $this->log('POST', $endpoint, $response->status(), $response->body());

        if ($response->failed()) {
            $json = $response->json() ?? [];
            throw new RuntimeException($json['message'] ?? "eSIM Go POST {$endpoint} failed: HTTP {$response->status()}");
        }

        return $response->json() ?? [];
    }

    private function log(string $method, string $endpoint, int $status, string $body): void
    {
        Log::info('esimgo.request', [
            'method' => $method,
            'endpoint' => $endpoint,
            'status' => $status,
            'body_preview' => Str::limit($body, 500),
        ]);
    }
}
