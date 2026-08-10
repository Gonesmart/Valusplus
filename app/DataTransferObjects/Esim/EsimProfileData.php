<?php

namespace App\DataTransferObjects\Esim;

use Carbon\CarbonInterface;

/**
 * The installation + usage snapshot a provider returns for one eSIM. Nullable
 * throughout: providers fill different subsets, and async allocation means some
 * fields only appear once the profile is ready.
 */
final readonly class EsimProfileData
{
    public function __construct(
        public ?string $iccid = null,
        public ?string $imsi = null,
        public ?string $eid = null,
        public ?string $activationCode = null,
        public ?string $qrCodeUrl = null,
        public ?string $smdpAddress = null,
        public ?string $apn = null,
        public ?string $status = null,
        public ?int $dataAmountBytes = null,
        public ?int $dataUsedBytes = null,
        public ?CarbonInterface $expiresAt = null,
    ) {}
}
