<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

/**
 * Optional — deliberately NOT part of SmsProviderInterface, so SMSPool/Get A Text
 * (which have no sync command) are unaffected. Implemented by providers whose
 * catalog is large/dynamic enough to warrant a bulk pull (Daisy, Hero) rather than
 * manual seeding, via `php artisan providers:sync {provider}`.
 */
interface SupportsCatalogSync
{
    /**
     * @return Collection<int, array{
     *     provider_service_code: string,
     *     service_name: string,
     *     provider_country_code: string,
     *     country_name: string,
     *     cost: float,
     * }>
     */
    public function syncCatalog(): Collection;
}
