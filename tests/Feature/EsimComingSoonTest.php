<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\EsimPlan;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * eSIM "coming soon" holding state (admin-toggleable `esim_coming_soon`).
 * Customers see the coming-soon page; admins bypass to preview the live store.
 */
class EsimComingSoonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'esim.feature_enabled' => true,
            'esim.esim_go.enabled' => true,
            'esim.esim_access.enabled' => true,
        ]);
    }

    private function activePlan(): void
    {
        EsimPlan::create([
            'provider' => 'esim_go', 'provider_plan_code' => 'go_us_1gb',
            'name' => 'United States 1GB 7 Days', 'country_name' => 'United States',
            'data_amount_bytes' => 1_000_000_000, 'duration_days' => 7,
            'provider_cost' => 2.00, 'customer_price' => 3.00, 'is_active' => true,
        ]);
    }

    public function test_customer_sees_coming_soon_when_toggled_on(): void
    {
        Setting::set('esim_coming_soon', '1');
        $this->activePlan();

        $this->actingAs(User::factory()->create())->get(route('esim.index'))
            ->assertOk()
            ->assertSee('Coming soon', false)
            ->assertDontSee('United States 1GB 7 Days');
    }

    public function test_admin_bypasses_coming_soon(): void
    {
        Setting::set('esim_coming_soon', '1');
        $this->activePlan();

        $this->actingAs(User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]))
            ->get(route('esim.index'))
            ->assertOk()
            ->assertSee('United States 1GB 7 Days');
    }

    public function test_sidebar_disables_esim_links_with_coming_badge_for_customers(): void
    {
        Setting::set('esim_coming_soon', '1');

        $html = $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Coming')
            ->getContent();

        // The customer sees no clickable link to the eSIM store while coming soon.
        $this->assertStringNotContainsString('href="'.route('esim.index').'"', $html);
    }

    public function test_admin_keeps_clickable_esim_links(): void
    {
        Setting::set('esim_coming_soon', '1');

        $html = $this->actingAs(User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]))
            ->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('href="'.route('esim.index').'"', $html);
    }

    public function test_storefront_normal_when_toggle_off(): void
    {
        Setting::set('esim_coming_soon', '0');
        $this->activePlan();

        $this->actingAs(User::factory()->create())->get(route('esim.index'))
            ->assertOk()
            ->assertSee('United States 1GB 7 Days');
    }
}
