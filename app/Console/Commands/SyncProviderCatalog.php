<?php

namespace App\Console\Commands;

use App\Contracts\SupportsCatalogSync;
use App\Exceptions\Providers\ProviderApiException;
use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\Setting;
use App\Services\PricingCalculator;
use App\Services\ProviderManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Pulls a provider's service/country/price catalog and upserts it into the existing
 * services/countries/service_pricing tables — no new schema, these are already
 * provider-agnostic. New Service rows land is_active=false (map/curate the popular
 * ones on the existing admin Services & Pricing page before they go live); new
 * Country rows default active so a synced provider has somewhere to sell into.
 *
 * Only providers implementing SupportsCatalogSync can be synced this way — all
 * four (SMSPool, Get A Text, Daisy, Hero) do.
 *
 * Deliberately resolves via ProviderManager::realDriver(), NOT driver() — sync is
 * read-only (a bulk pricing/service-list call, never a rent call), so it stays
 * decoupled from PROVIDERS_FAKE. This lets a demo show a real, priced catalog
 * while PROVIDERS_FAKE=true keeps every purchase fake and zero-spend.
 */
class SyncProviderCatalog extends Command
{
    protected $signature = 'providers:sync {provider : Provider key (smspool, getatext, daisy, or hero)}';

    protected $description = "Pull a provider's service/country/price catalog and upsert it into the local catalog";

    public function handle(ProviderManager $providers, PricingCalculator $pricing): int
    {
        $key = $this->argument('provider');

        // Unconditional — logged BEFORE resolving, so if the command exits before
        // ever reaching a provider's HTTP call (e.g. realDriver() returns null, or
        // resolves to something unexpected), that's visible in the same log file
        // as sms_activate.request rather than only in CLI stdout that might not
        // get captured. This is what answers "why did provider X log nothing at
        // all" without needing to guess.
        Log::info('providers.sync.start', [
            'provider' => $key,
            'config' => config("providers.{$key}"),
        ]);

        $provider = $providers->realDriver($key);

        Log::info('providers.sync.resolved', [
            'provider' => $key,
            'resolved_class' => $provider === null ? null : $provider::class,
            'implements_catalog_sync' => $provider instanceof SupportsCatalogSync,
        ]);

        if (! $provider instanceof SupportsCatalogSync) {
            $this->error("Provider [{$key}] does not support catalog sync.");

            return self::FAILURE;
        }

        try {
            $rows = $provider->syncCatalog();
        } catch (ProviderApiException $e) {
            // Previously uncaught — a rejected request (bad key, no balance, etc.)
            // would either crash with a raw stack trace or, worse, get silently
            // swallowed by the provider's own parsing and report "Synced 0 catalog
            // row(s)" as if it succeeded. Now it's unambiguous. One combined
            // message (not two separate error() calls) so the sentinel and the
            // troubleshooting pointer are guaranteed to land in the same output.
            $this->error(
                "[{$key}] rejected the sync request: {$e->getMessage()} (sentinel: {$e->sentinel}). ".
                'Check the stored API key in admin Settings, and see storage/logs/laravel.log '.
                '("sms_activate.request") for the exact request/response.',
            );

            return self::FAILURE;
        }

        $defaultMarkup = (float) Setting::get('default_markup_percentage', 0);

        $newServices = 0;
        $newCountries = 0;

        foreach ($rows as $row) {
            $country = Country::query()->firstOrCreate(
                ['provider' => $key, 'provider_country_code' => $row['provider_country_code']],
                ['name' => $row['country_name'], 'is_active' => true],
            );

            if ($country->wasRecentlyCreated) {
                $newCountries++;
            }

            $service = Service::query()->firstOrNew([
                'provider' => $key,
                'provider_service_code' => $row['provider_service_code'],
            ]);
            $isNewService = ! $service->exists;

            $service->fill([
                'name' => $service->exists ? $service->name : $row['service_name'],
                'is_active' => $service->exists ? $service->is_active : false,
                'last_synced_at' => now(),
            ])->save();

            if ($isNewService) {
                $newServices++;
            }

            $existingPricing = ServicePricing::query()
                ->where('service_id', $service->id)
                ->where('country_id', $country->id)
                ->first();

            $userPrice = $existingPricing?->markup_value !== null
                ? $pricing->calculateUserPriceForMarkup($row['cost'], [
                    'value' => (float) $existingPricing->markup_value,
                    'type' => $existingPricing->markup_type ?? 'percent',
                ])
                : $pricing->calculateUserPrice($row['cost'], $defaultMarkup);

            ServicePricing::query()->updateOrCreate(
                ['service_id' => $service->id, 'country_id' => $country->id],
                [
                    'cost' => $row['cost'],
                    'user_price' => $userPrice,
                    'last_synced_at' => now(),
                ],
            );
        }

        $this->info(
            "Synced {$rows->count()} catalog row(s) for [{$key}] — {$newServices} new service(s), ".
            "{$newCountries} new country(ies). New services are inactive until reviewed on the ".
            'admin Services & Pricing page.',
        );

        return self::SUCCESS;
    }
}
