<?php

namespace App\DataTransferObjects;

final readonly class NowPaymentsPayment
{
    public function __construct(
        public string $paymentId,
        public string $payAddress,
        public string $payCurrency,
        public float $payAmount,
        public float $priceAmount,
        public ?string $expirationEstimateDate,
        public ?string $purchaseId,
    ) {}
}
