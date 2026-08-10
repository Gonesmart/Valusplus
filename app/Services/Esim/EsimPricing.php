<?php

namespace App\Services\Esim;

use App\Models\EsimPlan;
use App\Models\Setting;
use App\Services\PricingCalculator;

/**
 * Turns a plan's provider_cost (USD) into a customer_price (USD), reusing the
 * SMS PricingCalculator so both products share one markup + FX engine. A
 * per-plan markup override wins; otherwise the global default percentage
 * applies, exactly like service_pricing. provider_cost is never mutated here
 * (MASTER §38).
 */
class EsimPricing
{
    public function __construct(private readonly PricingCalculator $calc) {}

    public function customerPrice(EsimPlan $plan): float
    {
        $cost = (float) $plan->provider_cost;

        if ($plan->markup_value === null) {
            return $this->calc->calculateUserPrice($cost, (float) Setting::get('default_markup_percentage', 0));
        }

        return $this->calc->calculateUserPriceForMarkup($cost, [
            'value' => (float) $plan->markup_value,
            'type' => $plan->markup_type ?? 'percent',
        ]);
    }

    /**
     * Recompute and persist customer_price on a plan (after a cost sync or a
     * markup edit). Returns the new price.
     */
    public function reprice(EsimPlan $plan): float
    {
        $price = $this->customerPrice($plan);
        $plan->forceFill(['customer_price' => $price])->save();

        return $price;
    }

    public function ngn(float $usd): float
    {
        return $this->calc->convertUsdToNgn($usd);
    }
}
