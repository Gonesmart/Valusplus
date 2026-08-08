<?php

namespace App\DataTransferObjects;

use App\Enums\OrderStatus;

final readonly class OrderStatusResult
{
    public function __construct(
        public OrderStatus $status,
        public ?string $code = null,
        public ?string $fullCode = null,
    ) {}
}
