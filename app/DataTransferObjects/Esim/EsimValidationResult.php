<?php

namespace App\DataTransferObjects\Esim;

/**
 * A pre-purchase availability/price check. eSIM Go documents a `validate` order
 * mode; providers without one return ok=true from a cheap catalogue re-read.
 * `cost` is the provider's quoted USD cost when known.
 */
final readonly class EsimValidationResult
{
    public function __construct(
        public bool $ok,
        public ?float $cost = null,
        public ?string $message = null,
    ) {}
}
