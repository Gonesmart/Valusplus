<?php

namespace App\Enums;

/**
 * State of an approved vendor account. A `vendors` row exists only once an
 * application is approved; Suspended revokes selling without deleting history.
 */
enum VendorStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
