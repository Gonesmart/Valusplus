<?php

namespace App\Enums;

/**
 * Lifecycle of a user's request to become a marketplace vendor. Applications
 * are NEVER auto-approved (MASTER §4): a normal user gains seller access only
 * when an admin explicitly approves.
 */
enum VendorApplicationStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
