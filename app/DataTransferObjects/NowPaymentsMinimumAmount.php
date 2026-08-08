<?php

namespace App\DataTransferObjects;

final readonly class NowPaymentsMinimumAmount
{
    public function __construct(
        public string $currencyFrom,
        public string $currencyTo,
        public float $minAmount,
        public float $fiatEquivalent,
    ) {}
}
