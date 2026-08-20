<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\CanonicalService;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\User;
use App\Services\CanonicalCatalog;
use App\Services\ProviderPerformance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Provider routing: Hero is a last-resort backup for the US (poor US delivery),
 * so Get A Text / Daisy are preferred there even when Hero is cheaper; elsewhere
 * Hero is a normal provider. On top of that, a provider that delivers codes
 * badly over the last 24h (late cancels / expiries) is deprioritised to backup
 * everywhere.
 */
class ProviderRoutingTest extends TestCase
{
    use RefreshDatabase;

    private CanonicalService $canonical;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->canonical = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
    }

    private function offer(string $provider, string $countryName, float $cost, float $userPrice): void
    {
        $n = ++$this->seq;
        $country = Country::create([
            'name' => $countryName, 'iso_code' => null,
            'provider' => $provider, 'provider_country_code' => (string) $n, 'is_active' => true,
        ]);
        $service = Service::create([
            'name' => 'WhatsApp', 'canonical_service_id' => $this->canonical->id,
            'provider' => $provider, 'provider_service_code' => 'wa'.$n, 'is_active' => true,
        ]);
        ServicePricing::create([
            'service_id' => $service->id, 'country_id' => $country->id,
            'cost' => $cost, 'user_price' => $userPrice,
        ]);
    }

    private function providersInOrder(string $countryName): array
    {
        return app(CanonicalCatalog::class)
            ->offersFor($this->canonical, $countryName)
            ->pluck('provider')->all();
    }

    public function test_hero_is_backup_for_us_even_when_it_is_the_cheapest(): void
    {
        $this->offer('hero', 'United States', 0.30, 1.30);     // cheapest, but backup for US
        $this->offer('getatext', 'United States', 0.50, 1.50);
        $this->offer('daisy', 'United States', 0.55, 1.55);

        // Preferred (getatext, daisy) come first cheapest-wise; hero is LAST.
        $this->assertSame(['getatext', 'daisy', 'hero'], $this->providersInOrder('United States'));

        // The quote is the cheapest PREFERRED offer, not hero's lower price.
        $cheapest = app(CanonicalCatalog::class)->cheapestOffer($this->canonical, 'United States');
        $this->assertSame('getatext', $cheapest->provider);
        $this->assertSame(1.50, $cheapest->userPrice);
    }

    public function test_hero_is_preferred_for_non_us_when_cheapest(): void
    {
        $this->offer('hero', 'Nigeria', 0.30, 1.30);      // cheapest, and NOT backup outside the US
        $this->offer('smspool', 'Nigeria', 0.50, 1.50);

        $this->assertSame(['hero', 'smspool'], $this->providersInOrder('Nigeria'));
        $this->assertSame('hero', app(CanonicalCatalog::class)->cheapestOffer($this->canonical, 'Nigeria')->provider);
    }

    public function test_hero_still_used_for_us_when_it_is_the_only_option(): void
    {
        $this->offer('hero', 'United States', 0.30, 1.30);

        // No preferred alternative exists, so hero is used (it's the only offer).
        $this->assertSame(['hero'], $this->providersInOrder('United States'));
    }

    public function test_a_provider_with_poor_recent_delivery_is_deprioritised_everywhere(): void
    {
        // Seed smspool with a poor last-24h record: 2 completed, 8 late cancels
        // (>6 min) => 20% success, below the 60% threshold, sample >= 8.
        $buyer = User::factory()->create(['role' => UserRole::User]);
        $country = Country::create(['name' => 'Nigeria', 'iso_code' => null, 'provider' => 'smspool', 'provider_country_code' => '900']);
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => 'wa']);

        $make = function (string $status, ?int $cancelMinutes) use ($buyer, $service, $country) {
            $order = Order::create([
                'user_id' => $buyer->id, 'provider' => 'smspool', 'provider_order_id' => uniqid(),
                'service_id' => $service->id, 'country_id' => $country->id, 'phone_number' => '+234',
                'cost' => 0.3, 'user_price' => 0.5, 'profit' => 0.2, 'status' => $status,
            ]);
            $created = now()->subHours(2);
            $order->forceFill([
                'created_at' => $created,
                'cancelled_at' => $cancelMinutes !== null ? $created->copy()->addMinutes($cancelMinutes) : null,
            ])->save();
        };

        for ($i = 0; $i < 2; $i++) {
            $make(OrderStatus::Completed->value, null);
        }
        for ($i = 0; $i < 8; $i++) {
            $make(OrderStatus::Cancelled->value, 10); // late cancel: code never came
        }

        $perf = app(ProviderPerformance::class);
        $perf->refresh();

        $this->assertContains('smspool', $perf->deprioritizedProviders());

        // Now smspool is deprioritised: even as the cheapest, it's routed behind
        // a healthy alternative for a non-US country.
        $this->offer('smspool', 'Kenya', 0.30, 1.30);
        $this->offer('hero', 'Kenya', 0.60, 1.60);

        $this->assertSame(['hero', 'smspool'], $this->providersInOrder('Kenya'));
    }

    public function test_admin_can_view_the_provider_performance_page(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->get(route('admin.provider-performance.index'))
            ->assertOk()
            ->assertSee('Provider Performance')
            ->assertSee('Success rate');
    }

    public function test_a_paused_provider_is_excluded_from_offers_but_others_are_not(): void
    {
        $this->offer('smspool', 'Nigeria', 0.30, 1.30);   // cheapest, will be paused
        $this->offer('hero', 'Nigeria', 0.60, 1.60);

        \App\Support\ProviderPause::pause('smspool');

        // smspool is gone entirely; hero (untouched) is what's quoted/routed.
        $this->assertSame(['hero'], $this->providersInOrder('Nigeria'));
        $this->assertSame('hero', app(CanonicalCatalog::class)->cheapestOffer($this->canonical, 'Nigeria')->provider);

        // Resuming brings it back.
        \App\Support\ProviderPause::resume('smspool');
        $this->assertSame(['smspool', 'hero'], $this->providersInOrder('Nigeria'));
    }

    public function test_service_disappears_when_its_only_provider_is_paused(): void
    {
        $this->offer('hero', 'Nigeria', 0.60, 1.60); // the only provider for this service

        \App\Support\ProviderPause::pause('hero');

        $this->assertTrue($this->providersInOrder('Nigeria') === []);
        $this->assertNull(app(CanonicalCatalog::class)->cheapestOffer($this->canonical, 'Nigeria'));
        // Storefront list drops the service too (nothing buyable).
        $available = app(CanonicalCatalog::class)->availableForCountry('Nigeria');
        $this->assertCount(0, $available);
    }

    public function test_admin_can_pause_and_resume_a_provider(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->post(route('admin.provider-performance.toggle-pause', 'hero'))->assertRedirect();
        $this->assertTrue(\App\Support\ProviderPause::isPaused('hero'));

        $this->actingAs($admin)->post(route('admin.provider-performance.toggle-pause', 'hero'))->assertRedirect();
        $this->assertFalse(\App\Support\ProviderPause::isPaused('hero'));
    }

    public function test_pausing_an_unknown_provider_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->post(route('admin.provider-performance.toggle-pause', 'not-a-provider'))->assertNotFound();
    }
}
