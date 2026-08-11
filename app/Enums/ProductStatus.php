<?php

namespace App\Enums;

/**
 * Publish state of a vendor product. Only Active products with available
 * inventory appear in the storefront.
 */
enum ProductStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Active = 'active';
    case Paused = 'paused';
    case Rejected = 'rejected';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Tailwind pill class for the admin/vendor status badge. */
    public function pill(): string
    {
        return match ($this) {
            self::Active => 'pill-green',
            self::Pending => 'pill-amber',
            self::Rejected => 'pill-rose',
            self::Paused => 'pill-slate',
            self::Draft => 'pill-slate',
        };
    }
}
