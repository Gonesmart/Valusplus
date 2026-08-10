<?php

namespace App\Enums;

/**
 * Lifecycle of an eSIM order. Unlike the SMS side (where a number is live
 * immediately), eSIM Access provisions ASYNCHRONOUSLY, hence a distinct
 * Provisioning state between a taken order and a ready profile.
 */
enum EsimOrderStatus: string
{
    case Pending = 'pending';           // internal order created, provider not yet called
    case Provisioning = 'provisioning'; // provider accepted, profile not yet allocated
    case Completed = 'completed';       // profile ready, QR/activation delivered
    case Failed = 'failed';             // provider rejected / terminal provisioning failure
    case Refunded = 'refunded';         // customer refunded (may or may not be provider-refunded)
    case Cancelled = 'cancelled';       // cancelled before activation

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Failed, self::Refunded, self::Cancelled], true);
    }

    /**
     * A customer-facing status word. Never leaks provider internals.
     */
    public function customerLabel(): string
    {
        return match ($this) {
            self::Pending, self::Provisioning => 'Provisioning',
            self::Completed => 'Ready',
            self::Failed => 'Failed',
            self::Refunded => 'Refunded',
            self::Cancelled => 'Cancelled',
        };
    }
}
