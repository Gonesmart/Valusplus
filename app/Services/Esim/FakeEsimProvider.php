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
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Deterministic mock eSIM provider. The ONLY thing tests and demo mode ever
 * hit, eSIM Access has no sandbox and every real call spends money, so the full
 * purchase → provision → refund flow is exercised entirely through this class
 * (ESIM_FAKE=true). It never makes a network call.
 *
 * Everything derives from the transaction id / iccid so results are stable
 * across a test run. Provisioning is returned as immediately Completed (the
 * happy path); the async provisioning/reconcile path is covered against the
 * real adapter with Http::fake, not here.
 */
class FakeEsimProvider implements EsimProviderInterface
{
    public function syncPlans(): Collection
    {
        return collect([
            [
                'provider_plan_code' => 'FAKE-US-1GB-7D',
                'slug' => 'fake-us-1gb-7d',
                'name' => 'United States 1GB 7 Days',
                'description' => 'Demo plan',
                'country_code' => 'US',
                'country_name' => 'United States',
                'region' => null,
                'data_amount_bytes' => 1_000_000_000,
                'unlimited' => false,
                'duration_days' => 7,
                'speed' => '4G/5G',
                'provider_cost' => 2.50,
                'currency' => 'USD',
                'supports_topup' => true,
                'raw' => [],
            ],
            [
                'provider_plan_code' => 'FAKE-EU-5GB-30D',
                'slug' => 'fake-eu-5gb-30d',
                'name' => 'Europe 5GB 30 Days',
                'description' => 'Demo plan',
                'country_code' => null,
                'country_name' => null,
                'region' => 'Europe',
                'data_amount_bytes' => 5_000_000_000,
                'unlimited' => false,
                'duration_days' => 30,
                'speed' => '4G/5G',
                'provider_cost' => 7.00,
                'currency' => 'USD',
                'supports_topup' => true,
                'raw' => [],
            ],
        ]);
    }

    public function getTopupPlans(string $iccid): Collection
    {
        return $this->syncPlans()->where('supports_topup', true)->values();
    }

    public function validatePurchase(EsimPlan $plan): EsimValidationResult
    {
        return new EsimValidationResult(ok: true, cost: (float) $plan->provider_cost);
    }

    public function purchase(EsimPlan $plan, string $transactionId, array $options = []): EsimPurchaseResult
    {
        return new EsimPurchaseResult(
            providerOrderRef: 'FAKE-'.substr(hash('sha256', $transactionId), 0, 16),
            status: EsimOrderStatus::Completed,
            profile: $this->profileFor($plan, $transactionId),
            cost: (float) $plan->provider_cost,
        );
    }

    public function getOrderStatus(string $providerOrderRef): EsimOrderStatusResult
    {
        return new EsimOrderStatusResult(
            status: EsimOrderStatus::Completed,
            profile: new EsimProfileData(
                iccid: $this->iccidFor($providerOrderRef),
                activationCode: 'LPA:1$fake.smdp$'.$this->iccidFor($providerOrderRef),
                qrCodeUrl: 'https://placehold.co/240x240?text=eSIM',
                smdpAddress: 'fake.smdp.example',
                status: 'RELEASED',
            ),
        );
    }

    public function getProfile(string $iccid): EsimProfileData
    {
        return new EsimProfileData(
            iccid: $iccid,
            imsi: '0010101'.substr(hash('sha256', $iccid), 0, 8),
            activationCode: 'LPA:1$fake.smdp$'.$iccid,
            qrCodeUrl: 'https://placehold.co/240x240?text=eSIM',
            smdpAddress: 'fake.smdp.example',
            apn: 'internet',
            status: 'INSTALLED',
            dataAmountBytes: 1_000_000_000,
            dataUsedBytes: 0,
            expiresAt: Carbon::now()->addDays(7),
        );
    }

    public function getUsage(string $iccid): EsimUsageData
    {
        return new EsimUsageData(
            dataAmountBytes: 1_000_000_000,
            dataUsedBytes: 250_000_000,
            expiresAt: Carbon::now()->addDays(5),
            status: 'INSTALLED',
        );
    }

    public function topUp(EsimPlan $plan, string $iccid, string $transactionId): EsimPurchaseResult
    {
        return new EsimPurchaseResult(
            providerOrderRef: 'FAKE-TOPUP-'.substr(hash('sha256', $transactionId), 0, 12),
            status: EsimOrderStatus::Completed,
            profile: $this->getProfile($iccid),
            cost: (float) $plan->provider_cost,
        );
    }

    public function cancel(string $providerOrderRef): bool
    {
        return true;
    }

    public function getBalance(): float
    {
        return 100.0;
    }

    public function supportsTopUp(): bool
    {
        return true;
    }

    private function iccidFor(string $seed): string
    {
        return '8910'.substr(preg_replace('/\D/', '', hash('sha256', $seed)).'0000000000000000', 0, 15);
    }

    private function profileFor(EsimPlan $plan, string $transactionId): EsimProfileData
    {
        $iccid = $this->iccidFor($transactionId);

        return new EsimProfileData(
            iccid: $iccid,
            imsi: '0010101'.substr(hash('sha256', $iccid), 0, 8),
            activationCode: 'LPA:1$fake.smdp$'.$iccid,
            qrCodeUrl: 'https://placehold.co/240x240?text=eSIM',
            smdpAddress: 'fake.smdp.example',
            apn: 'internet',
            status: 'RELEASED',
            dataAmountBytes: (int) $plan->data_amount_bytes,
            dataUsedBytes: 0,
            expiresAt: $plan->duration_days ? Carbon::now()->addDays((int) $plan->duration_days) : null,
        );
    }
}
