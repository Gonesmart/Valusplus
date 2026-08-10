<?php

namespace App\Enums;

/**
 * Vendor payout lifecycle (MASTER §16). A vendor requests a payout of their
 * available (released) earnings; the amount is reserved out of available the
 * moment it is Requested so it can't be double-spent. An admin then marks it
 * Paid after settling out-of-band (bank transfer), or Rejects it (the amount
 * returns to available). NGN throughout, vendor money is Naira-canonical.
 */
enum PayoutStatus: string
{
    case Requested = 'requested';
    case Paid = 'paid';
    case Rejected = 'rejected';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Requested still ties up available balance; Paid/Rejected are terminal. */
    public function reservesBalance(): bool
    {
        return $this === self::Requested;
    }
}
