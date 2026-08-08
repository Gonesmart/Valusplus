<?php

namespace App\Enums;

enum WebhookSource: string
{
    case TransactPay = 'transactpay';
    case SmsPool = 'smspool';
    case GetAText = 'getatext';
    case Daisy = 'daisy';
    case NowPayments = 'nowpayments';
}
