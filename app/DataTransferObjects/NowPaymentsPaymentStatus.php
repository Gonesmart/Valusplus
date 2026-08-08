<?php

namespace App\DataTransferObjects;

final readonly class NowPaymentsPaymentStatus
{
    public function __construct(
        public string $paymentId,
        public string $paymentStatus,
        public float $priceAmount,
        public ?string $priceCurrency,
        public ?float $payAmount,
        public ?float $actuallyPaid,
        public ?string $payCurrency,
        public ?string $orderId,
        public ?string $parentPaymentId,
    ) {}
}
