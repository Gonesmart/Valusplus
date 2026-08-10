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
}
