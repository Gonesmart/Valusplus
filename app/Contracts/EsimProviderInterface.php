<?php

namespace App\Contracts;

use App\DataTransferObjects\Esim\EsimOrderStatusResult;
use App\DataTransferObjects\Esim\EsimProfileData;
use App\DataTransferObjects\Esim\EsimPurchaseResult;
use App\DataTransferObjects\Esim\EsimUsageData;
use App\DataTransferObjects\Esim\EsimValidationResult;
use App\Models\EsimPlan;
use Illuminate\Support\Collection;

/**
 * Every eSIM provider (eSIM Access, eSIM Go, and any future one) implements
 * this and only this. App code never calls a provider directly, it resolves a
 * driver through EsimProviderManager. Adapted from MASTER §36 to real provider
 * capabilities: an operation a provider cannot do reports "unsupported"
 * (supportsTopUp() false, cancel() false) rather than being forced.
 */
interface EsimProviderInterface
{
    /**
     * Pull the provider catalogue and normalise it to plan rows for upsert.
     * READ-ONLY (never a purchase), so it is safe to run against the real API
     * even while ESIM_FAKE routes purchases to the mock.
     *
     * @return Collection<int, array{
     *     provider_plan_code: string, slug: ?string, name: string,
     *     description: ?string, country_code: ?string, country_name: ?string,
     *     region: ?string, data_amount_bytes: ?int, unlimited: bool,
     *     duration_days: ?int, speed: ?string, provider_cost: float,
     *     currency: string, supports_topup: bool, raw: array<string, mixed>
     * }>
     */
    public function syncPlans(): Collection;

    /**
     * Top-up plans compatible with an already-provisioned eSIM. Empty when the
     * provider/plan has no top-up path (never guess compatibility).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getTopupPlans(string $iccid): Collection;

    /**
     * Optional pre-purchase price/availability check. Providers without a
     * validate mode return ok=true from a light catalogue re-read.
     */
    public function validatePurchase(EsimPlan $plan): EsimValidationResult;

    /**
     * Order one profile of $plan. $transactionId is OUR idempotency anchor and
     * is passed to the provider so a retry never provisions twice. May return a
     * Provisioning result (async allocation) or Completed with a profile.
     *
     * @param  array<string, mixed>  $options
     */
    public function purchase(EsimPlan $plan, string $transactionId, array $options = []): EsimPurchaseResult;

    public function getOrderStatus(string $providerOrderRef): EsimOrderStatusResult;

    public function getProfile(string $iccid): EsimProfileData;

    public function getUsage(string $iccid): EsimUsageData;

    /**
     * Top up an existing eSIM with more data. $transactionId is the idempotency
     * anchor, same as purchase().
     */
    public function topUp(EsimPlan $plan, string $iccid, string $transactionId): EsimPurchaseResult;

    /**
     * Cancel an unactivated eSIM/order. Returns false (rather than throwing) if
     * the provider will not cancel it in its current state.
     */
    public function cancel(string $providerOrderRef): bool;

    /**
     * Our remaining balance at the provider, for admin monitoring only.
     */
    public function getBalance(): float;

    public function supportsTopUp(): bool;
}
