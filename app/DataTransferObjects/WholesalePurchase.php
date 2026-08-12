<?php

namespace App\DataTransferObjects;

/**
 * The result of a wholesale purchase: the upstream order reference and the
 * delivered credential string(s). One quantity yields one credential.
 */
class WholesalePurchase
{
    /**
     * @param  list<string>  $credentials  raw delimited credential strings
     * @param  array<string, mixed>  $raw  the untouched provider response
     */
    public function __construct(
        public readonly string $externalOrderId,
        public readonly array $credentials,
        public readonly array $raw = [],
    ) {}

    public function firstCredential(): ?string
    {
        return $this->credentials[0] ?? null;
    }
}
