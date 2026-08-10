<?php

namespace App\Enums;

/**
 * Buyer dispute lifecycle (MASTER §17). A dispute is opened by the buyer inside
 * the 48-hour protection window. While it is ACTIVE (Open or Under Review) the
 * order's vendor earning is frozen: the release job must skip it. An admin
 * resolves it either for the vendor (release) or the buyer (refund + revoke
 * credential access).
 */
enum DisputeStatus: string
{
    case Open = 'open';
    case UnderReview = 'under_review';
    case ResolvedRelease = 'resolved_release'; // vendor favour: order released
    case ResolvedRefund = 'resolved_refund';   // buyer favour: order refunded

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::UnderReview => 'Under review',
            self::ResolvedRelease => 'Resolved (released)',
            self::ResolvedRefund => 'Resolved (refunded)',
        };
    }

    /** An active dispute blocks the order's earning from releasing. */
    public function isActive(): bool
    {
        return in_array($this, [self::Open, self::UnderReview], true);
    }

    public function isResolved(): bool
    {
        return ! $this->isActive();
    }
}
