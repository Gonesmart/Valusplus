<?php

namespace App\Support;

use App\Services\PricingCalculator;

/**
 * Display-only formatting. The storefront shows NGN only — this never
 * touches USD amounts used for wallet/ledger arithmetic (see PricingCalculator).
 */
class Money
{
    public static function ngn(float $amount): string
    {
        return '₦'.number_format($amount, 2);
    }

    public static function usd(float $amount): string
    {
        return '$'.number_format($amount, 2);
    }

    /**
     * Convert a USD amount (wallet/order-denominated) to a formatted NGN
     * string using the admin-set rate + buffer. Used wherever a stored USD
     * value needs to be shown to the user.
     */
    public static function ngnFromUsd(float $usd): string
    {
        return self::ngn(app(PricingCalculator::class)->convertUsdToNgn($usd));
    }

    /**
     * Deposit-row display: NGN-rail deposits show their naira amount; a null
     * amount_ngn (a non-NGN rail, e.g. crypto — see CLAUDE.md) shows the USD
     * amount instead, so it's never misrendered as "₦0.00".
     */
    public static function depositAmount(int|string|float|null $amountNgn, int|string|float $amountUsd): string
    {
        return $amountNgn !== null ? self::ngn((float) $amountNgn) : self::usd((float) $amountUsd);
    }
}
