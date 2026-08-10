<?php

namespace App\DataTransferObjects\Esim;

use App\Enums\EsimOrderStatus;

/**
 * The result of polling a provider for an order's provisioning state. When the
 * profile has been allocated, `profile` carries the installation data.
 */
final readonly class EsimOrderStatusResult
{
    public function __construct(
        public EsimOrderStatus $status,
        public ?EsimProfileData $profile = null,
        public ?string $failureReason = null,
    ) {}
}
