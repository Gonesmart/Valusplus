<?php

namespace App\DataTransferObjects;

/**
 * One provider's offer for a canonical service in a specific country. All
 * money is USD. `provider` is the RAW provider key (e.g. "smspool"), never a
 * customer-facing label, callers that render this to a customer must mask it
 * through Provider::label().
 */
final class CanonicalOffer
{
    public function __construct(
        public readonly int $canonicalServiceId,
        public readonly string $country,
        public readonly string $provider,
        public readonly int $servicePricingId,
        public readonly int $serviceId,
        public readonly int $countryId,
        public readonly float $cost,
        public readonly float $userPrice,
    ) {}
}
