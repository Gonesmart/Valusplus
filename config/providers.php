<?php

use App\Services\Providers\DaisyProvider;
use App\Services\Providers\FakeSmsProvider;
use App\Services\Providers\GetATextProvider;
use App\Services\Providers\HeroProvider;
use App\Services\Providers\SmsPoolProvider;

return [

    /*
    |--------------------------------------------------------------------------
    | SMS Provider Registry
    |--------------------------------------------------------------------------
    |
    | Maps a provider key (as stored in the `provider` column on countries,
    | services, and orders) to the concrete class implementing
    | App\Contracts\SmsProviderInterface. Adding a third provider later means
    | adding one class + one entry here, ProviderManager itself never changes.
    |
    | PROVIDERS_FAKE routes both to FakeSmsProvider instead, for local/demo
    | use only, so the storefront and order flow can be driven end-to-end
    | without ever calling the real, live-key, no-sandbox SMSPool/Get A Text
    | APIs. Must never be true outside local development.
    |
    */

    'smspool' => [
        'class' => env('PROVIDERS_FAKE', false) ? FakeSmsProvider::class : SmsPoolProvider::class,
        // Lets `providers:check` hit the real API for a read-only auth/balance/
        // catalog check regardless of PROVIDERS_FAKE, see ProviderManager::realDriver().
        // Never used for purchases; getBalance/getServices/getCountries only.
        'real_class' => SmsPoolProvider::class,
        'enabled' => true,
        // Our own TTL ceiling, matching Daisy/Hero, SmsPoolProvider takes
        // whichever of this and the provider's own expires_in is sooner.
        'rental_ttl_minutes' => 20,
    ],

    'getatext' => [
        'class' => env('PROVIDERS_FAKE', false) ? FakeSmsProvider::class : GetATextProvider::class,
        'real_class' => GetATextProvider::class,
        'enabled' => true,
        // Our own TTL ceiling, matching Daisy/Hero, GetATextProvider takes
        // whichever of this and the provider's own end_time is sooner.
        'rental_ttl_minutes' => 20,
    ],

    'daisy' => [
        'class' => env('PROVIDERS_FAKE', false) ? FakeSmsProvider::class : DaisyProvider::class,
        // Always the real class, never swapped to the fake, catalog sync
        // (ProviderManager::realDriver()) is read-only (getPrices/getServicesList/
        // getBalance, never a rent call) so it stays decoupled from PROVIDERS_FAKE:
        // you can sync a real catalog for the demo while purchases stay fake.
        'real_class' => DaisyProvider::class,
        'enabled' => true,
        // Daisy surge-prices, every rent call must carry a max_price ceiling.
        // OrderService::purchaseNumber() injects it centrally; see that class.
        'requires_max_price' => true,
        // Daisy's docs give no expiry field for a standard (non-LTR) rental.
        'rental_ttl_minutes' => 20,
    ],

    'hero' => [
        'class' => env('PROVIDERS_FAKE', false) ? FakeSmsProvider::class : HeroProvider::class,
        'real_class' => HeroProvider::class,
        'enabled' => true,
        'requires_max_price' => true,
        'rental_ttl_minutes' => 20,
    ],

    /*
    |--------------------------------------------------------------------------
    | Masked storefront servers
    |--------------------------------------------------------------------------
    |
    | Single source of truth for which real provider fills each masked
    | "Server N" slot under each number-type tab. The customer only ever sees
    | "USA" / "International" / "Server 1" / "Server 2", never a provider key
    | from this array. See App\Enums\Provider for the label()/adminLabel() mask.
    |
    */
    'servers' => [
        'usa' => [1 => 'getatext', 2 => 'daisy'],
        'international' => [1 => 'smspool', 2 => 'hero'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Panel/tab labels
    |--------------------------------------------------------------------------
    |
    | Single source for the masked labels shown for each server slot above, | the sidebar link text and the storefront tab-strip text. Keyed by the
    | same tab key DashboardController::buildTabs() derives from `servers`
    | (us1/us2/intl1/intl2). Never hardcode these strings per view.
    |
    */
    'panel_labels' => [
        'us1' => ['tab' => 'USA 1', 'sidebar' => 'USA Server 1'],
        'us2' => ['tab' => 'USA 2', 'sidebar' => 'USA Server 2'],
        'intl1' => ['tab' => 'Intl S1', 'sidebar' => 'All Country 1'],
        'intl2' => ['tab' => 'Intl S2', 'sidebar' => 'All Country 2'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Routing priority (backup providers + performance deprioritisation)
    |--------------------------------------------------------------------------
    |
    | A provider marked "backup" for a country is tried LAST in the buy
    | waterfall (after every other provider, regardless of price) and is
    | excluded from the storefront quote when a non-backup alternative exists,
    | so what's shown is what's charged. `backup_only` is the static rule:
    | Hero has a poor US code-delivery rate, so for the United States we prefer
    | Get A Text / Daisy even when Hero is cheaper; for every other country Hero
    | stays a normal provider (it's the only alternative there for now).
    |
    | `performance` drives the DYNAMIC rule: every `refresh_hours`, the last
    | `window_hours` of terminal orders are scored per provider; a provider that
    | falls below `success_threshold` (with at least `min_sample` judged orders)
    | is deprioritised to backup across all countries, so a provider that keeps
    | delivering codes late (customers cancel after `late_cancel_minutes`) or not
    | at all is not preferred on price alone. It's still used when it's the only
    | option for a service/country.
    |
    */
    'backup_only' => [
        'hero' => ['United States'],
    ],

    'performance' => [
        'window_hours' => 24,
        'refresh_hours' => 48,
        'min_sample' => 8,
        'late_cancel_minutes' => 6,
        'success_threshold' => 0.60,
    ],

];
