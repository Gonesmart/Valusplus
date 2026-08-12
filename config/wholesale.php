<?php

use App\Services\Wholesale\ClassyTeeProvider;

return [

    /*
    |--------------------------------------------------------------------------
    | Wholesale reselling providers
    |--------------------------------------------------------------------------
    |
    | Upstream account wholesalers whose catalogue we import into the marketplace
    | (deny-by-default; an admin allowlists and imports individual items). Each
    | key maps to a class implementing App\Contracts\WholesaleProvider. The API
    | key is normally set (encrypted) in admin Settings; the env value is only a
    | fallback. `label` is admin-only, customers never see the provider name (an
    | imported product is owned by the reserved "Valusplus Supply" vendor).
    |
    */

    'classytee' => [
        'class' => ClassyTeeProvider::class,
        'label' => 'ClassyTee',
        'base_url' => env('CLASSYTEE_BASE_URL', 'https://classyteelogs.com.ng/api/v1'),
        'api_key' => env('CLASSYTEE_API_KEY'),
        'enabled' => true,
    ],

];
