<?php

namespace App\DataTransferObjects;

/**
 * Result of a server-side POST /payment/order/verify call. This — never the
 * raw webhook payload — is the source of truth for whether a payment is real.
 *
 * TransactPay statusId lifecycle: 1 Initiated, 2 Pending, 3 Awaiting-Confirmation,
 * 4 Failed, 5 Successful, 6 Reversed, 7 Processing.
 */
final readonly class TransactPayVerification
{
    public function __construct(
        public int $statusId,
        public string $status,
        public ?string $reference,
        public ?float $amount,
        public ?string $currency,
    ) {}

    public function isSuccessful(): bool
    {
        return $this->statusId === 5;
    }

    /**
     * A terminal non-success (failed/reversed) — safe to mark the deposit
     * failed. Pending/processing states are non-terminal and left alone.
     */
    public function isFailed(): bool
    {
        return in_array($this->statusId, [4, 6], true);
    }
}
