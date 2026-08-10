<?php

namespace App\Enums;

/**
 * Marketplace order lifecycle (MASTER §12). A wallet purchase delivers the
 * account instantly, so it lands in Held: the buyer has the credentials, while
 * the vendor's earning is held through the buyer-protection window before it
 * Releases (Phase 2). Refunded/Cancelled are terminal and revoke credential
 * access.
 */
enum MarketOrderStatus: string
{
    case Held = 'held';         // delivered to buyer; funds in buyer-protection hold
    case Released = 'released'; // protection cleared; vendor earning available (Phase 2)
    case Disputed = 'disputed'; // buyer opened a dispute in the window (Phase 2)
    case Refunded = 'refunded'; // buyer refunded; credential access revoked
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Whether a buyer may still read the delivered credentials. Only an active,
     * non-reversed purchase grants access.
     */
    public function grantsCredentialAccess(): bool
    {
        return in_array($this, [self::Held, self::Released], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Released, self::Refunded, self::Cancelled], true);
    }
}
