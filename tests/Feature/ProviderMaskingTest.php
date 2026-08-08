<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CLAUDE.md's non-negotiable rule: customers never see a real supplier name.
 * The storefront is a single flat 4-tab strip (USA 1/USA 2/Intl S1/Intl S2), each
 * tab a masked server directly — this proves it still leaks nothing across
 * all 4 real providers live on the page at once.
 */
class ProviderMaskingTest extends TestCase
{
    use RefreshDatabase;

    private const FORBIDDEN = ['smspool', 'getatext', 'daisy', 'hero', 'daisysms', 'hero-sms'];

    public function test_dashboard_never_leaks_a_real_provider_name(): void
    {
        // Deliberately generic names — must not embed the real provider string,
        // otherwise the test would flag its own fixture data as a "leak".
        foreach (['smspool', 'getatext', 'daisy', 'hero'] as $provider) {
            $service = Service::create(['name' => 'WhatsApp', 'provider' => $provider, 'provider_service_code' => 'svc']);
            $country = Country::create(['name' => 'Test Country', 'iso_code' => 'US', 'provider' => $provider, 'provider_country_code' => 'C1']);
            ServicePricing::create(['service_id' => $service->id, 'country_id' => $country->id, 'cost' => 0.40, 'user_price' => 0.55]);
        }

        $user = User::factory()->create(['email_verified_at' => now()]);

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        $lowerHtml = strtolower($html);

        foreach (self::FORBIDDEN as $needle) {
            $this->assertStringNotContainsString($needle, $lowerHtml, "Rendered dashboard HTML leaked the raw provider string [{$needle}].");
        }

        // The masked labels must still be present — proves this isn't a false
        // negative from the page failing to render the four tabs at all.
        $this->assertStringContainsString('USA 1', $html);
        $this->assertStringContainsString('USA 2', $html);
        $this->assertStringContainsString('Intl S1', $html);
        $this->assertStringContainsString('Intl S2', $html);
    }
}
