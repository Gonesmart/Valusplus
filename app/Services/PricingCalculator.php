<?php

namespace App\Services;

use App\Models\ServicePricing;
use App\Models\Setting;
use InvalidArgumentException;

/**
 * All money here is USD until convertUsdToNgn() — NGN is display/charge-only,
 * computed from a manually-set rate (never a live FX pull).
 */
class PricingCalculator
{
    // A 1000% markup is already absurd; kept as the existing bound, just
    // named instead of a magic number.
    private const MAX_PERCENT_MARKUP = 1000.0;

    // Typical margins are hundreds to low thousands of naira. ₦100,000
    // catches a fat-fingered extra zero while leaving 100x headroom, and
    // sits well inside markup_value's decimal(10,2) column capacity.
    private const MAX_FLAT_MARKUP_NGN = 100000.0;

    /**
     * Per-service/per-country override wins; otherwise fall back to the
     * global default markup percentage in settings.
     */
    public function resolveMarkupPercentage(ServicePricing $pricing): float
    {
        return $pricing->markup_value !== null
            ? (float) $pricing->markup_value
            : (float) Setting::get('default_markup_percentage', 0);
    }

    public function calculateUserPrice(float $cost, float $markupPercentage): float
    {
        return round($cost * (1 + $markupPercentage / 100), 4);
    }

    /**
     * Flat markup is a fixed NGN margin, converted to USD at the CURRENT
     * effective rate every time this runs (never cached at edit time) — a
     * flat ₦500 margin is meant to hold its real naira value, so it
     * deliberately shifts in USD terms whenever the admin changes
     * usd_ngn_rate. Do not "fix" this by storing a frozen USD amount instead.
     */
    public function calculateUserPriceFlat(float $cost, float $flatNgnMarkup): float
    {
        return round($cost + $this->convertNgnToUsd($flatNgnMarkup), 4);
    }

    /**
     * @param  array{value: float, type: string}  $markup
     */
    public function calculateUserPriceForMarkup(float $cost, array $markup): float
    {
        return $markup['type'] === 'flat'
            ? $this->calculateUserPriceFlat($cost, $markup['value'])
            : $this->calculateUserPrice($cost, $markup['value']);
    }

    public function userPriceFor(ServicePricing $pricing): float
    {
        if ($pricing->markup_value === null) {
            return $this->calculateUserPrice((float) $pricing->cost, (float) Setting::get('default_markup_percentage', 0));
        }

        return $this->calculateUserPriceForMarkup((float) $pricing->cost, [
            'value' => (float) $pricing->markup_value,
            'type' => $pricing->markup_type ?? 'percent',
        ]);
    }

    /**
     * Parses the admin's single markup input box. A trailing '%' (after
     * trimming whitespace) means percent; anything else is a flat naira
     * amount — this is the ONLY signal, so "25%" and "25" are deliberately
     * different markups (a 25% margin vs a flat ₦25 margin), not the same
     * value spelled two ways. Blank means "use the global default", exactly
     * as an empty field always has.
     *
     * @return array{value: float, type: string}|null
     *
     * @throws InvalidArgumentException with a message safe to show the admin.
     */
    public function parseMarkupInput(?string $raw): ?array
    {
        $trimmed = trim((string) $raw);

        if ($trimmed === '') {
            return null;
        }

        $isPercent = str_ends_with($trimmed, '%');
        $numberPart = trim($isPercent ? substr($trimmed, 0, -1) : $trimmed);

        if (! is_numeric($numberPart)) {
            throw new InvalidArgumentException("\"{$trimmed}\" isn't a valid markup — enter a percentage like 25% or a flat naira amount like 500.");
        }

        $value = (float) $numberPart;
        $type = $isPercent ? 'percent' : 'flat';

        if ($type === 'flat' && ($value <= 0 || $value > self::MAX_FLAT_MARKUP_NGN)) {
            throw new InvalidArgumentException('A flat markup must be greater than ₦0 and at most ₦100,000.');
        }

        if ($type === 'percent' && ($value < 0 || $value > self::MAX_PERCENT_MARKUP)) {
            throw new InvalidArgumentException('A percentage markup must be between 0 and 1000.');
        }

        return ['value' => $value, 'type' => $type];
    }

    /**
     * usd_ngn_rate with the admin's small margin buffer baked in.
     */
    public function effectiveUsdNgnRate(): float
    {
        $rate = (float) Setting::get('usd_ngn_rate', 0);
        $bufferPercent = (float) Setting::get('usd_ngn_buffer_percent', 0);

        return round($rate * (1 + $bufferPercent / 100), 4);
    }

    public function convertUsdToNgn(float $usdAmount): float
    {
        return round($usdAmount * $this->effectiveUsdNgnRate(), 2);
    }

    /**
     * Deposits come in as NGN (TransactPay) and must be credited to the
     * USD-denominated wallet. Uses the same admin-set rate + buffer, so a
     * deposit is worth slightly less USD than the raw mid-rate — the buffer
     * is our FX margin in both directions.
     */
    public function convertNgnToUsd(float $ngnAmount): float
    {
        $rate = $this->effectiveUsdNgnRate();

        return $rate > 0 ? round($ngnAmount / $rate, 4) : 0.0;
    }
}
