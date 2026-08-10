<?php

namespace App\Enums;

/**
 * Commission tiers (MASTER §14). The platform fee falls as a vendor's
 * qualifying sales grow. Tier is DERIVED from auditable qualifying sales
 * (MASTER §15), never a hand-editable column trusted on its own.
 *
 *   Tier 1 (default)  15% fee / 85% vendor  threshold ₦0
 *   Tier 2            10% fee / 90% vendor  threshold ₦1,000,000
 *   Tier 3             5% fee / 95% vendor  threshold ₦10,000,000
 */
enum VendorTier: string
{
    case Tier1 = 'tier1';
    case Tier2 = 'tier2';
    case Tier3 = 'tier3';

    /** Platform commission percentage for this tier. */
    public function feePercent(): float
    {
        return match ($this) {
            self::Tier1 => 15.0,
            self::Tier2 => 10.0,
            self::Tier3 => 5.0,
        };
    }

    public function vendorPercent(): float
    {
        return 100.0 - $this->feePercent();
    }

    /** Qualifying-sales threshold in NGN to reach this tier. */
    public function thresholdNgn(): float
    {
        return match ($this) {
            self::Tier1 => 0.0,
            self::Tier2 => 1_000_000.0,
            self::Tier3 => 10_000_000.0,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Tier1 => 'Tier 1',
            self::Tier2 => 'Tier 2',
            self::Tier3 => 'Tier 3',
        };
    }

    /**
     * The highest tier whose NGN threshold is met by the given qualifying
     * sales. Ordered high-to-low so the best qualifying tier wins.
     */
    public static function forQualifyingSalesNgn(float $ngn): self
    {
        foreach ([self::Tier3, self::Tier2, self::Tier1] as $tier) {
            if ($ngn >= $tier->thresholdNgn()) {
                return $tier;
            }
        }

        return self::Tier1;
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Tier1 => self::Tier2,
            self::Tier2 => self::Tier3,
            self::Tier3 => null,
        };
    }
}
