<?php

namespace Tests\Feature;

use App\Models\EsimPlan;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * esim:sync pulls a provider catalogue (READ-ONLY, real adapter + Http::fake)
 * and upserts plans as inactive, recomputing customer_price from the global
 * markup. New plans must never auto-activate.
 */
class EsimSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['esim.esim_go.enabled' => true]);
    }

    public function test_sync_imports_plans_inactive_and_prices_them(): void
    {
        Setting::set('default_markup_percentage', '100'); // 100% markup

        Http::fake([
            '*/catalogue*' => Http::response(['bundles' => [[
                'name' => 'esim_1GB_US',
                'description' => 'United States 1GB',
                'countries' => [['iso' => 'US', 'name' => 'United States']],
                'dataAmount' => 1000,   // MB → 1,000,000,000 bytes
                'duration' => 7,
                'price' => 2.50,
                'currency' => 'USD',
            ]]]),
        ]);

        $this->artisan('esim:sync', ['provider' => 'esim_go'])->assertSuccessful();

        $plan = EsimPlan::where('provider_plan_code', 'esim_1GB_US')->first();
        $this->assertNotNull($plan);
        $this->assertFalse($plan->is_active);                 // never auto-active
        $this->assertSame(1_000_000_000, (int) $plan->data_amount_bytes);
        $this->assertEqualsWithDelta(2.50, (float) $plan->provider_cost, 0.0001);
        $this->assertEqualsWithDelta(5.00, (float) $plan->customer_price, 0.0001); // +100%

        // Re-sync keeps the admin's activation/markup, only refreshes cost.
        $plan->update(['is_active' => true]);
        $this->artisan('esim:sync', ['provider' => 'esim_go'])->assertSuccessful();
        $this->assertTrue($plan->fresh()->is_active);
    }

    public function test_regional_bundle_with_a_non_iso_country_field_imports_cleanly(): void
    {
        // eSIM Go reuses `iso` for region names on regional bundles (e.g.
        // "Caribbean"), which would overflow country_code and once aborted the
        // whole sync. It must import with country_code null, not crash.
        Http::fake([
            '*/catalogue*' => Http::response(['bundles' => [
                [
                    'name' => 'esim_1GB_7D_RCA',
                    'description' => 'eSIM, 1GB, 7 Days, Caribbean',
                    'countries' => [['name' => 'Caribbean', 'region' => 'Caribbean', 'iso' => 'Caribbean']],
                    'dataAmount' => 1000, 'duration' => 7, 'price' => 6.54, 'currency' => 'USD',
                ],
                [
                    'name' => 'esim_1GB_7D_AE',
                    'description' => 'eSIM, 1GB, 7 Days, UAE',
                    'countries' => [['name' => 'United Arab Emirates', 'region' => 'Middle East', 'iso' => 'AE']],
                    'dataAmount' => 1000, 'duration' => 7, 'price' => 2.26, 'currency' => 'USD',
                ],
            ]]),
        ]);

        $this->artisan('esim:sync', ['provider' => 'esim_go'])->assertSuccessful();

        $regional = EsimPlan::where('provider_plan_code', 'esim_1GB_7D_RCA')->first();
        $this->assertNotNull($regional);
        $this->assertNull($regional->country_code);              // region, not a code
        $this->assertSame('Caribbean', $regional->country_name);

        // A real single-country bundle keeps its ISO code (upper-cased).
        $this->assertSame('AE', EsimPlan::where('provider_plan_code', 'esim_1GB_7D_AE')->first()->country_code);
    }
}
