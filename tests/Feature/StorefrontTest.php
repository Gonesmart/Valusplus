<?php

namespace Tests\Feature;

use App\Models\CanonicalService;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Increment 2: the unified storefront. One catalogue, one price per service,
 * cheapest provider resolved server-side at buy time (no fallback waterfall
 * yet). Two hard rules exercised here: the customer never sees a provider
 * name, and the price shown is the cheapest provider's.
 */
class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('usd_ngn_rate', '1400');
        Setting::set('usd_ngn_buffer_percent', '0');
    }

    /**
     * Links a provider offer (service + country + pricing) to a canonical
     * service in a country ISO.
     */
    private function offer(CanonicalService $c, string $provider, string $iso, float $cost, float $userPrice, bool $active = true): void
    {
        $service = Service::create([
            'name' => $c->name, 'canonical_service_id' => $c->id,
            'provider' => $provider, 'provider_service_code' => 'code-'.$provider, 'is_active' => $active,
        ]);
        $country = Country::create([
            'name' => 'United States', 'iso_code' => $iso,
            'provider' => $provider, 'provider_country_code' => $provider === 'smspool' ? '1' : 'US', 'is_active' => true,
        ]);
        ServicePricing::create([
            'service_id' => $service->id, 'country_id' => $country->id,
            'cost' => $cost, 'user_price' => $userPrice,
        ]);
    }

    private function user(): User
    {
        return User::factory()->create(['email_verified_at' => now(), 'balance' => 10]);
    }

    public function test_storefront_lists_the_service_once_at_the_cheapest_price_and_hides_provider_names(): void
    {
        $c = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $this->offer($c, 'smspool', 'US', cost: 0.30, userPrice: 0.38);   // cheapest
        $this->offer($c, 'getatext', 'US', cost: 0.50, userPrice: 0.65);

        $response = $this->actingAs($this->user())
            ->get(route('dashboard', ['country' => 'United States']))
            ->assertOk()
            ->assertSee('WhatsApp');

        // Cheapest price shown (0.38 * 1400 = 532), never the pricier one (910).
        $response->assertSee('532');
        $response->assertDontSee('910');

        // Masking: no raw or admin provider name anywhere in the page.
        foreach (['smspool', 'getatext', 'SMSPool', 'Get A Text', 'hero', 'daisy'] as $leak) {
            $response->assertDontSee($leak);
        }
    }

    public function test_dashboard_is_the_storefront_with_no_server_tabs(): void
    {
        $response = $this->actingAs($this->user())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Buy a Number')
            // The live recent-orders panel survived the retirement.
            ->assertSee('Recent SMS Orders')
            ->assertSee('data-recent-orders-panel', false);

        // The old per-provider "server" tabs are gone.
        foreach (['USA Server 1', 'USA Server 2', 'All Country 1', 'All Country 2'] as $tab) {
            $response->assertDontSee($tab);
        }
    }

    public function test_storefront_hides_a_service_with_no_active_offer(): void
    {
        $c = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $this->offer($c, 'smspool', 'US', cost: 0.30, userPrice: 0.38, active: false);

        $this->actingAs($this->user())
            ->get(route('dashboard', ['country' => 'United States']))
            ->assertOk()
            // No buy form is rendered (assertDontSee('WhatsApp') would trip on
            // the search box's example placeholder, not a real listing).
            ->assertDontSee('name="canonical_service_id"', false)
            ->assertSee('No services available here yet');
    }

    public function test_buy_resolves_the_cheapest_provider_and_creates_an_order(): void
    {
        $c = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $this->offer($c, 'getatext', 'US', cost: 0.50, userPrice: 0.65);
        $this->offer($c, 'smspool', 'US', cost: 0.30, userPrice: 0.38);   // cheapest

        // Only the cheapest provider's endpoint is faked; preventStrayRequests
        // proves the pricier provider is never called.
        Http::preventStrayRequests();
        Http::fake([
            'api.smspool.net/purchase/sms' => Http::response([
                'success' => 1, 'number' => 15551234567, 'phonenumber' => '15551234567',
                'order_id' => 555, 'expires_in' => 600, 'cost' => 0.30, 'message' => 'ok',
            ]),
        ]);

        $user = $this->user();

        $this->actingAs($user)
            ->post(route('storefront.buy'), ['canonical_service_id' => $c->id, 'country' => 'United States'])
            ->assertRedirectContains('/orders/');

        $order = Order::sole();
        $this->assertSame('smspool', $order->provider);
        $this->assertSame('15551234567', $order->phone_number);
        // Charged the cheapest provider's user_price.
        $this->assertSame('0.3800', (string) $order->user_price);
        // Wallet debited by that same amount.
        $this->assertSame('9.6200', $user->fresh()->balance);
    }

    public function test_buy_with_no_available_offer_errors_and_charges_nothing(): void
    {
        $c = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $this->offer($c, 'smspool', 'US', cost: 0.30, userPrice: 0.38, active: false); // no active offer

        Http::preventStrayRequests(); // any provider call would fail the test

        $user = $this->user();

        $this->actingAs($user)
            ->post(route('storefront.buy'), ['canonical_service_id' => $c->id, 'country' => 'United States'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, Order::count());
        $this->assertSame('10.0000', $user->fresh()->balance);
    }
}
