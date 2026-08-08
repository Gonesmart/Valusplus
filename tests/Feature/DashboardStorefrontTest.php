<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The single 4-tab storefront (USA 1/USA 2/Intl S1/Intl S2, no nested server
 * sub-toggle) with a country-first International flow: "1. Select Country"
 * (pre-rendered, bounded by country count) -> "2. Select Service" (fetched on
 * demand once a country is picked — DashboardController::servicesForCountry()).
 * Inverted from an earlier service-first build; the same performance property
 * holds (never pre-render the full service x country catalog).
 */
class DashboardStorefrontTest extends TestCase
{
    use RefreshDatabase;

    private const FORBIDDEN = ['smspool', 'getatext', 'daisy', 'hero', 'daisysms', 'hero-sms'];

    private function user(): User
    {
        return User::factory()->create(['email_verified_at' => now()]);
    }

    /** @return array{0: Country, 1: array<int, Service>} */
    private function makeHeroCountryWithManyServices(int $serviceCount = 5): array
    {
        $country = Country::create(['name' => 'Kazakhstan', 'iso_code' => 'KZ', 'provider' => 'hero', 'provider_country_code' => '2']);
        $services = [];

        for ($i = 1; $i <= $serviceCount; $i++) {
            $service = Service::create(['name' => "Service {$i}", 'provider' => 'hero', 'provider_service_code' => "svc{$i}", 'is_active' => true]);
            ServicePricing::create(['service_id' => $service->id, 'country_id' => $country->id, 'cost' => 0.10, 'user_price' => 0.15]);
            $services[] = $service;
        }

        return [$country, $services];
    }

    public function test_dashboard_renders_a_single_flat_four_tab_strip(): void
    {
        $html = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()->getContent();

        foreach (['USA 1', 'USA 2', 'Intl S1', 'Intl S2'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        // No nested server sub-toggle left anywhere in the markup.
        $this->assertStringNotContainsString('data-server-button', $html);
        $this->assertStringNotContainsString('data-server-panel', $html);
    }

    public function test_sidebar_tab_param_selects_the_matching_panel_as_active(): void
    {
        $html = $this->actingAs($this->user())->get(route('dashboard', ['tab' => 'intl2']))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-tab-panel="intl2"\s+class="mt-4\s*"/', $html);
    }

    public function test_international_panel_lists_a_country_once_regardless_of_service_count(): void
    {
        [$country] = $this->makeHeroCountryWithManyServices(50);

        $html = $this->actingAs($this->user())->get(route('dashboard', ['tab' => 'intl2']))->assertOk()->getContent();

        // Deduplicated: the country appears exactly once in the country
        // combobox, not once per service — this is the property that keeps the
        // page cheap regardless of how large a country's service list gets.
        $this->assertSame(1, substr_count($html, 'data-value="'.$country->id.'"'));
    }

    /**
     * Pins the exact HTML contract app.js's combobox + country-first wiring
     * depends on, verified against real rendered output.
     */
    public function test_country_first_panel_has_the_html_contract_appjs_expects(): void
    {
        [$country] = $this->makeHeroCountryWithManyServices(1);

        $html = $this->actingAs($this->user())->get(route('dashboard', ['tab' => 'intl2']))->assertOk()->getContent();

        $this->assertStringContainsString('data-country-first-panel', $html);
        $this->assertStringContainsString('data-country-combobox', $html);
        $this->assertStringContainsString('data-service-combobox', $html);
        $this->assertMatchesRegularExpression('/<li[^>]*data-combobox-option[^>]*data-value="'.$country->id.'"/', $html);
        // The service combobox starts disabled until a country is picked.
        $this->assertMatchesRegularExpression('/data-combobox-toggle[^>]*disabled/', $html);
    }

    public function test_services_for_country_returns_only_that_countrys_services(): void
    {
        [$country, $services] = $this->makeHeroCountryWithManyServices(3);

        // A second, unrelated country+service must never appear in the response.
        $otherCountry = Country::create(['name' => 'Unrelated Land', 'iso_code' => 'ZZ', 'provider' => 'hero', 'provider_country_code' => '999']);
        $otherService = Service::create(['name' => 'UnrelatedService', 'provider' => 'hero', 'provider_service_code' => 'other', 'is_active' => true]);
        ServicePricing::create(['service_id' => $otherService->id, 'country_id' => $otherCountry->id, 'cost' => 0.10, 'user_price' => 0.15]);

        $html = $this->actingAs($this->user())
            ->get(route('dashboard.country-services', $country))
            ->assertOk()
            ->getContent();

        foreach ($services as $service) {
            $this->assertStringContainsString($service->name, $html);
        }
        $this->assertStringNotContainsString('UnrelatedService', $html);
    }

    public function test_services_for_country_404s_on_an_inactive_country(): void
    {
        $country = Country::create(['name' => 'Inactive Country', 'iso_code' => 'XX', 'provider' => 'hero', 'provider_country_code' => '999', 'is_active' => false]);

        $this->actingAs($this->user())
            ->get(route('dashboard.country-services', $country))
            ->assertNotFound();
    }

    /**
     * A customer must not be able to tell "this country ID doesn't exist"
     * apart from "it exists but isn't curated yet" — both must 404 identically.
     */
    public function test_services_for_country_404s_identically_for_nonexistent_and_inactive_ids(): void
    {
        $inactive = Country::create(['name' => 'Inactive', 'iso_code' => 'YY', 'provider' => 'hero', 'provider_country_code' => '998', 'is_active' => false]);

        $inactiveResponse = $this->actingAs($this->user())->get(route('dashboard.country-services', $inactive));
        $nonexistentResponse = $this->actingAs($this->user())->get('/dashboard/countries/999999/services');

        $inactiveResponse->assertNotFound();
        $nonexistentResponse->assertNotFound();
        $this->assertSame($inactiveResponse->getStatusCode(), $nonexistentResponse->getStatusCode());
    }

    public function test_services_for_country_requires_authentication(): void
    {
        [$country] = $this->makeHeroCountryWithManyServices(1);

        $this->get(route('dashboard.country-services', $country))->assertRedirect(route('login'));
    }

    /**
     * Masking audit across every new/changed customer-facing surface: the
     * dashboard page (4-tab strip, country-first panel) and the
     * services-for-country endpoint. Zero raw provider strings anywhere.
     */
    public function test_new_storefront_surfaces_never_leak_a_real_provider_name(): void
    {
        [$country] = $this->makeHeroCountryWithManyServices(3);
        // Also seed a Daisy/SMSPool/Get A Text row so all four providers are live
        // on the page at once. Deliberately generic names — must not embed the
        // real provider string, or the test would flag its own fixture as a leak.
        foreach (['smspool', 'getatext', 'daisy'] as $provider) {
            $svc = Service::create(['name' => 'Telegram', 'provider' => $provider, 'provider_service_code' => 'svc', 'is_active' => true]);
            $ctry = Country::create(['name' => 'Test Country', 'iso_code' => 'US', 'provider' => $provider, 'provider_country_code' => 'C1']);
            ServicePricing::create(['service_id' => $svc->id, 'country_id' => $ctry->id, 'cost' => 0.40, 'user_price' => 0.55]);
        }

        $user = $this->user();

        $dashboardHtml = strtolower($this->actingAs($user)->get(route('dashboard', ['tab' => 'intl2']))->assertOk()->getContent());
        $servicesHtml = strtolower($this->actingAs($user)->get(route('dashboard.country-services', $country))->assertOk()->getContent());

        foreach (self::FORBIDDEN as $needle) {
            $this->assertStringNotContainsString($needle, $dashboardHtml, "Dashboard leaked [{$needle}].");
            $this->assertStringNotContainsString($needle, $servicesHtml, "Services-for-country partial leaked [{$needle}].");
        }
    }
}
