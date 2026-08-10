<?php

namespace App\DataTransferObjects\Esim;

use App\Enums\EsimOrderStatus;

/**
 * The outcome of a provider purchase/top-up call. `status` distinguishes a
 * synchronous "ready now" (Completed, profile attached) from an accepted-but-
 * pending allocation (Provisioning, profile null until a later status poll or
 * webhook). `cost` is the provider's real charge in USD when they report it.
 */
final readonly class EsimPurchaseResult
{
    public function __construct(
        public string $providerOrderRef,
        public EsimOrderStatus $status,
        public ?EsimProfileData $profile = null,
        public ?float $cost = null,
    ) {}
}
