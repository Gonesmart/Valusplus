<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Marketplace feature flag
    |--------------------------------------------------------------------------
    |
    | Master switch for the whole digital-asset marketplace (vendor onboarding,
    | storefront, vendor dashboard, admin marketplace screens). Off by default
    | so the module stays dormant until it's ready to go live. Hydrated from a
    | DB Setting (marketplace_enabled) in AppServiceProvider so it can be
    | toggled from the admin UI without editing .env, same pattern as eSIM.
    |
    */
    'feature_enabled' => (bool) env('MARKETPLACE_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Buyer protection
    |--------------------------------------------------------------------------
    |
    | Marketplace funds are held before a vendor's earning becomes withdrawable
    | (MASTER §13). A buyer can dispute within this window; after it clears with
    | no active dispute, the pending earning is released to the vendor's
    | available balance.
    |
    */
    'protection_hours' => (int) env('MARKETPLACE_PROTECTION_HOURS', 48),

];
