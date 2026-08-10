<?php

namespace App\Enums;

/**
 * Publish state of a vendor product. Only Active products with available
 * inventory appear in the storefront.
 */
enum ProductStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Paused = 'paused';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
