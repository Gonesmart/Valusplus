<?php

namespace App\Enums;

enum DepositStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Failed = 'failed';
    case PartiallyPaid = 'partially_paid';
    case Expired = 'expired';
    case Refunded = 'refunded';
}
