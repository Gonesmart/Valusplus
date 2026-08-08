<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\Setting;
use App\Services\PricingCalculator;
use App\Services\Providers\FakeSmsProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * `php artisan providers:sync` upserts into the existing, already provider-agnostic
 * services/countries/service_pricing tables — no new schema. New Service rows land
 * inactive (curated/mapped later on the admin Services & Pricing page); Country rows
 * default active. Only Daisy/Hero implement SupportsCatalogSync — SMSPool/Get A Text
 * have no sync command, untouched by this.
 */
class SyncProviderCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_daisy_creates_inactive_service_and_active_country(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(json_encode([
                'ds' => ['cost' => 0.45, 'count' => 120, 'multi' => 1],
            ])),
        ]);

        $this->artisan('providers:sync', ['provider' => 'daisy'])->assertSuccessful();

        $service = Service::where('provider', 'daisy')->where('provider_service_code', 'ds')->sole();
        $country = Country::where('provider', 'daisy')->where('provider_country_code', 'US')->sole();
        $pricing = ServicePricing::where('service_id', $service->id)->where('country_id', $country->id)->sole();

        $this->assertFalse($service->is_active);
        $this->assertTrue($country->is_active);
        $this->assertSame('0.4500', (string) $pricing->cost);
        $this->assertNotNull($pricing->last_synced_at);
    }

    public function test_sync_does_not_reactivate_or_rename_an_existing_service(): void
    {
        $country = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'daisy', 'provider_country_code' => 'US']);
        $service = Service::create([
            'name' => 'WhatsApp (curated name)',
            'provider' => 'daisy',
            'provider_service_code' => 'ds',
            'is_active' => true,
        ]);
        ServicePricing::create(['service_id' => $service->id, 'country_id' => $country->id, 'cost' => 0.30, 'user_price' => 0.40]);

        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(json_encode([
                'ds' => ['cost' => 0.50, 'count' => 90, 'multi' => 1],
            ])),
        ]);

        $this->artisan('providers:sync', ['provider' => 'daisy'])->assertSuccessful();

        $service->refresh();
        $this->assertSame('WhatsApp (curated name)', $service->name);
        $this->assertTrue($service->is_active);
        // Cost still refreshes on every sync — only the curated name/activation stick.
        $this->assertSame('0.5000', (string) $service->pricing()->sole()->cost);
    }

    /**
     * Regression: production has 70,345 service_pricing rows and every one of
     * them is markup_type = 'flat'. calculateUserPrice() treats its second
     * argument as a percentage — feeding it a flat markup_value directly would
     * silently misprice every row a sync touches. This proves the flat branch
     * is honoured, and explicitly proves it does NOT collapse to the (wrong)
     * percent result.
     */
    public function test_sync_recalculates_user_price_respecting_an_existing_flat_markup(): void
    {
        // Matches production (see CLAUDE.md: rate 1400, buffer 2%) so the flat
        // NGN markup converts to a non-zero USD margin — without a seeded
        // rate, convertNgnToUsd() short-circuits to 0.0 and the flat path
        // collapses to the raw cost, which would mask the exact bug this
        // test exists to catch (markup_type silently read as 'percent').
        Setting::set('usd_ngn_rate', 1400);
        Setting::set('usd_ngn_buffer_percent', 2);

        $country = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'daisy', 'provider_country_code' => 'US']);
        $service = Service::create([
            'name' => 'WhatsApp',
            'provider' => 'daisy',
            'provider_service_code' => 'ds',
            'is_active' => true,
        ]);
        ServicePricing::create([
            'service_id' => $service->id,
            'country_id' => $country->id,
            'cost' => 0.30,
            'user_price' => 0.40,
            'markup_value' => 500,
            'markup_type' => 'flat',
        ]);

        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(json_encode([
                'ds' => ['cost' => 0.45, 'count' => 120, 'multi' => 1],
            ])),
        ]);

        $this->artisan('providers:sync', ['provider' => 'daisy'])->assertSuccessful();

        $pricing = $service->pricing()->sole();
        $calculator = app(PricingCalculator::class);

        $this->assertSame(
            $calculator->calculateUserPriceFlat(0.45, 500),
            (float) $pricing->user_price,
        );
        $this->assertNotEquals(
            $calculator->calculateUserPrice(0.45, 500),
            (float) $pricing->user_price,
        );
        // Guards against the flat conversion silently collapsing to a no-op
        // (e.g. an unseeded/zero usd_ngn_rate) — the row must show SOME
        // margin over raw cost, not just "not the percent-branch value".
        $this->assertNotSame(0.45, (float) $pricing->user_price);
    }

    /**
     * Companion to the flat-markup regression above — proves the percent
     * branch (an existing markup_value with markup_type = 'percent') still
     * behaves exactly as before this change.
     */
    public function test_sync_recalculates_user_price_respecting_an_existing_percent_markup(): void
    {
        $country = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'daisy', 'provider_country_code' => 'US']);
        $service = Service::create([
            'name' => 'WhatsApp',
            'provider' => 'daisy',
            'provider_service_code' => 'ds',
            'is_active' => true,
        ]);
        ServicePricing::create([
            'service_id' => $service->id,
            'country_id' => $country->id,
            'cost' => 0.30,
            'user_price' => 0.40,
            'markup_value' => 20,
            'markup_type' => 'percent',
        ]);

        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(json_encode([
                'ds' => ['cost' => 0.45, 'count' => 120, 'multi' => 1],
            ])),
        ]);

        $this->artisan('providers:sync', ['provider' => 'daisy'])->assertSuccessful();

        $pricing = $service->pricing()->sole();
        $calculator = app(PricingCalculator::class);

        $this->assertSame(
            $calculator->calculateUserPrice(0.45, 20),
            (float) $pricing->user_price,
        );
    }

    /**
     * The demo workflow this exists for: sync a real catalog for Server 2 while
     * PROVIDERS_FAKE stays true so purchases remain fake/zero-spend. Simulates the
     * PROVIDERS_FAKE=true config swap directly and proves sync still hits the real
     * (here, Http::fake'd) provider rather than silently no-op'ing against the fake.
     */
    public function test_sync_ignores_the_providers_fake_swap(): void
    {
        config(['providers.daisy.class' => FakeSmsProvider::class]);

        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(json_encode([
                'ds' => ['cost' => 0.45, 'count' => 120, 'multi' => 1],
            ])),
        ]);

        $this->artisan('providers:sync', ['provider' => 'daisy'])->assertSuccessful();

        $this->assertSame(1, Service::where('provider', 'daisy')->count());
        Http::assertSent(fn ($request) => str_contains((string) $request->url(), 'daisysms.io'));
    }

    public function test_sync_fails_cleanly_for_an_unconfigured_provider(): void
    {
        // All four real providers implement SupportsCatalogSync now — this
        // exercises the "no real_class configured at all" path instead.
        $this->artisan('providers:sync', ['provider' => 'not-a-real-provider'])
            ->assertFailed()
            ->expectsOutputToContain('does not support catalog sync');
    }

    /**
     * The actual bug reported from a live demo server: a BAD_KEY response used to
     * be silently swallowed by the provider's own parsing, and this command would
     * print "Synced 0 catalog row(s)" as if nothing were wrong. Must fail loudly
     * and say why, with no rows ever upserted.
     */
    public function test_sync_fails_loudly_instead_of_reporting_zero_rows_on_bad_key(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response('BAD_KEY'),
        ]);

        // Artisan::call() + Artisan::output() instead of the $this->artisan()->
        // expectsOutputToContain() fluent chain — the latter proved unreliable for
        // multi-substring checks against a single wrapped error() line in this
        // environment; this is the same mechanism the other tests' assertFailed()
        // already exercises under the hood, just asserted directly and reliably.
        $exitCode = Artisan::call('providers:sync', ['provider' => 'daisy']);
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('rejected the sync request', $output);
        $this->assertStringContainsString('BAD_KEY', $output);
        $this->assertSame(0, Service::where('provider', 'daisy')->count());
    }
}
