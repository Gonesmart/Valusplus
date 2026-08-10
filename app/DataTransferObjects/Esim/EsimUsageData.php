<?php

namespace App\DataTransferObjects\Esim;

use Carbon\CarbonInterface;

/**
 * A usage snapshot for one eSIM, all data figures in bytes.
 */
final readonly class EsimUsageData
{
    public function __construct(
        public ?int $dataAmountBytes = null,
        public ?int $dataUsedBytes = null,
        public ?CarbonInterface $expiresAt = null,
        public ?string $status = null,
    ) {}
}
