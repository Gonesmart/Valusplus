<?php

namespace App\DataTransferObjects;

use Carbon\CarbonInterface;

final readonly class PurchasedNumber
{
    public function __construct(
        public string $providerOrderId,
        public string $phoneNumber,
        public float $cost,
        public CarbonInterface $expiresAt,
    ) {}
}
