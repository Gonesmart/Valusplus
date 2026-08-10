<?php

namespace App\Enums;

/**
 * State of a single account/inventory record (MASTER §10). Allocation is
 * atomic (row-locked): an Available item is the only kind a purchase may claim,
 * and it moves Available -> Sold within one locked transaction so two buyers
 * can never receive the same account.
 */
enum InventoryStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Sold = 'sold';
    case Disabled = 'disabled';
    case Refunded = 'refunded';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
