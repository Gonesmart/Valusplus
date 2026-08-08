<?php

namespace App\Enums;

enum TransactionType: string
{
    case Deposit = 'deposit';
    case Purchase = 'purchase';
    case Refund = 'refund';
    case Adjustment = 'adjustment';
}
