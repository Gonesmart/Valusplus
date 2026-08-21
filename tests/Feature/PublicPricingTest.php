<?php

namespace Tests\Feature;

use App\Models\CanonicalService;
use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Public pricing: the standalone /pricing page, its JSON feed, and the widgets
 * embedded on the homepage and ad landing page. Prices are public, but a
 * provider name never is (country + service + Naira only).
 */
class PublicPricingTest extends TestCase
{
    use RefreshDatabase;

    /** One active canonical service offered in the United States at a known price. */
    private function seedOffer(string $name = 'Messaging', string $provider = 'smspool', float $userPrice = 2.0): CanonicalService
    {
        $canonical = CanonicalService::create(['name' => $name, 'slug' => CanonicalService::slugFor($name)]);

        $service = Service::create([
            'name' => $name, 'provider' => $provider,
            'provider_service_code' => 'svc-'.uniqid(), 'is_active' => true,
            'canonical_service_id' => $canonical->id,
        ]);

        $country = Country::create([
            'name' => 'United States', 'iso_code' => null,
            'provider' => $provider, 'provider_country_code' => '1', 'is_active' => true,
        ]);

        ServicePricing::create([
            'service_id' => $service->id, 'country_id' => $country->id,
            'cost' => $userPrice * 0.7, 'user_price' => $userPrice,
        ]);

        Cache::flush();

        return $canonical;
    }

    public function test_pricing_page_renders_with_a_country_selector(): void
    {
        $this->seedOffer('Messaging');

        $this->get(route('pricing'))
            ->assertOk()
            ->assertSee('Virtual number pricing')
            ->assertSee('United States')           // an option in the flag picker
            ->assertSee('data-public-pricing', false)
            ->assertSee('Acceptable use');         // anti-illegal-usage notice
    }

    public function test_feed_returns_prices_for_a_country_without_a_provider_name(): void
    {
        $this->seedOffer('Messaging', 'smspool', 2.0);

        $res = $this->getJson(route('pricing.feed', ['country' => 'United States']))
            ->assertOk()
            ->assertJsonPath('country', 'United States')
            ->assertJsonPath('currency', 'NGN')
            ->assertJsonFragment(['name' => 'Messaging'])
            ->assertJsonStructure(['items' => [['canonical_service_id', 'name', 'price_ngn', 'logo']]]);

        // The masked business rule: no raw provider name anywhere in the payload.
        $this->assertStringNotContainsStringIgnoringCase('smspool', $res->getContent());
    }

    public function test_homepage_embeds_the_live_pricing_widget(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-public-pricing', false)
            ->assertSee(route('pricing.feed'), false)
            ->assertSee(route('pricing'), false);
    }

    public function test_landing_page_embeds_pricing_and_the_acceptable_use_policy(): void
    {
        $this->get(route('get-started'))
            ->assertOk()
            ->assertSee('data-public-pricing', false)
            ->assertSee(route('pricing.feed'), false)
            ->assertSee('Acceptable use')
            // Funnel-internal Anti-Fraud Policy link (not the homepage one).
            ->assertSee(route('get-started.policy'), false);
    }

    /**
     * Regression: the public pricing surfaces cached Collections, which the
     * database cache store deserialises to __PHP_Incomplete_Class in
     * production, 500ing every cache-HIT request. Force the database store and
     * hit each route twice to prove the second (cached) read still 200s.
     */
    public function test_cached_reads_do_not_break_with_the_database_cache_store(): void
    {
        config(['cache.default' => 'database']);
        $this->seedOffer('Messaging'); // flushes cache

        foreach (['/', route('pricing'), route('get-started')] as $url) {
            $this->get($url)->assertOk();      // cache miss (writes)
            $this->get($url)->assertOk();      // cache hit (reads back)
        }

        $this->getJson(route('pricing.feed', ['country' => 'United States']))->assertOk();
        $this->getJson(route('pricing.feed', ['country' => 'United States']))->assertOk();
    }

    public function test_country_selector_shows_image_flags(): void
    {
        $this->seedOffer('Messaging');

        // The same flagcdn image the dashboard uses, not an emoji in a <select>.
        $this->get(route('pricing'))->assertOk()->assertSee('flagcdn.com/w40/us.png', false);
    }

    public function test_signup_intent_from_a_pricing_card_preselects_the_storefront(): void
    {
        $this->seedOffer('Messaging');

        // Landing on register from a "Get" card stashes the intent.
        $this->get(route('register', ['ic' => 'United States', 'is' => 'Messaging']))
            ->assertOk();
        $this->assertSame(
            ['country' => 'United States', 'service' => 'Messaging'],
            session('buy_intent'),
        );

        // First storefront load consumes it: country pre-selected, search filled.
        $user = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Messaging')
            ->assertSee('United States');

        // Consumed once, not sticky.
        $this->assertNull(session('buy_intent'));
    }
}
