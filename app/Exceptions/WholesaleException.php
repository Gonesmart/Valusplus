<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A wholesale (reselling) provider call failed: bad/missing API key, upstream
 * out of stock, insufficient upstream balance, or an unexpected response. The
 * fulfilment flow catches this, refunds the buyer, and never leaves a stranded
 * debit. `outOfStock` distinguishes a clean "sold out" from a hard error.
 */
class WholesaleException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $outOfStock = false,
        public readonly bool $uncertain = false,
    ) {
        parent::__construct($message);
    }

    public static function outOfStock(string $message = 'This item is out of stock upstream.'): self
    {
        return new self($message, outOfStock: true);
    }

    /** A network failure DURING purchase: the upstream may have charged us. */
    public static function uncertain(string $message): self
    {
        return new self($message, uncertain: true);
    }
}
