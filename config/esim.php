<?php

use App\Services\Esim\EsimAccessProvider;
use App\Services\Esim\EsimGoProvider;
use App\Services\Esim\FakeEsimProvider;

return [

    /*
    |--------------------------------------------------------------------------
    | eSIM Provider Registry
    |--------------------------------------------------------------------------
    |
    | Maps an eSIM provider key (stored in the `provider` column on esim_plans,
    | esim_orders, esim_profiles) to the concrete class implementing
    | App\Contracts\EsimProviderInterface. Adding a third provider later means
    | adding one class + one entry here; EsimProviderManager never changes.
    |
    | ESIM_FAKE routes purchases to FakeEsimProvider so the storefront and the
    | full purchase → provision → refund flow can be driven end-to-end without
    | ever calling the real, live-key providers. eSIM Access has NO sandbox, so
    | this is the only safe way to test. `real_class` is still used for
    | read-only catalogue sync (never a purchase) regardless of ESIM_FAKE.
    |
    */

    'esim_access' => [
        'class' => env('ESIM_FAKE', false) ? FakeEsimProvider::class : EsimAccessProvider::class,
        'real_class' => EsimAccessProvider::class,
        'enabled' => (bool) env('ESIM_ACCESS_ENABLED', false),
        'base_url' => env('ESIM_ACCESS_BASE_URL', 'https://api.esimaccess.com'),
    ],

    'esim_go' => [
        'class' => env('ESIM_FAKE', false) ? FakeEsimProvider::class : EsimGoProvider::class,
        'real_class' => EsimGoProvider::class,
        'enabled' => (bool) env('ESIM_GO_ENABLED', false),
        'base_url' => env('ESIM_GO_BASE_URL', 'https://api.esim-go.com/v2.5/'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Provisioning
    |--------------------------------------------------------------------------
    |
    | eSIM Access allocates profiles asynchronously (docs: up to ~30s). The
    | reconcile command / status poll gives up waiting after this many minutes
    | and refunds the customer (terminal provisioning failure, MASTER §39).
    |
    */
    'provisioning_timeout_minutes' => (int) env('ESIM_PROVISIONING_TIMEOUT_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Storefront feature flag
    |--------------------------------------------------------------------------
    |
    | Master switch for the customer-facing eSIM storefront + sidebar links. Off
    | by default so the module stays dormant (admins can still configure plans /
    | providers) until you flip ESIM_ENABLED=true. A scalar, so it is ignored by
    | EsimProviderManager::enabledKeys() which only iterates provider arrays.
    |
    */
    'feature_enabled' => (bool) env('ESIM_ENABLED', false),

];
