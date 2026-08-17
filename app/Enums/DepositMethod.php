<?php

namespace App\Enums;

enum DepositMethod: string
{
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case VirtualAccount = 'virtual_account';
    case Crypto = 'crypto';
    case ManualTransfer = 'manual_transfer';
}
