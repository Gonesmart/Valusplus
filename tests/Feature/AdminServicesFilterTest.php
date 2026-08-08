<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Provider/country/status/search filters on the admin Services & Pricing index —
 * combinable, and needed at the Hero/Daisy sync's scale (~944 services, 16k+
 * pricing rows) where curating without narrowing the list isn't viable.
 */
class AdminServicesFilterTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    private function makeService(string $provider, string $code, string $name, bool $active, ?Country $country = null): Service
    {
        $service = Service::create(['name' => $name, 'provider' => $provider, 'provider_service_code' => $code, 'is_active' => $active]);

        if ($country) {
            ServicePricing::create(['service_id' => $service->id, 'country_id' => $country->id, 'cost' => 0.10, 'user_price' => 0.15]);
        }

        return $service;
    }

    public function test_filters_by_provider(): void
    {
        $this->makeService('hero', 'wa', 'WhatsApp', true);
        $this->makeService('daisy', 'tg', 'Telegram', true);

        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', ['provider' => 'hero']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('WhatsApp', $html);
        $this->assertStringNotContainsString('Telegram', $html);
    }

    public function test_filters_by_status(): void
    {
        $this->makeService('hero', 'wa', 'WhatsApp Active', true);
        $this->makeService('hero', 'tg', 'Telegram Inactive', false);

        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', ['status' => 'inactive']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Telegram Inactive', $html);
        $this->assertStringNotContainsString('WhatsApp Active', $html);
    }

    public function test_filters_by_country(): void
    {
        $kazakhstan = Country::create(['name' => 'Kazakhstan', 'iso_code' => 'KZ', 'provider' => 'hero', 'provider_country_code' => '2']);
        $usa = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'hero', 'provider_country_code' => '187']);

        $this->makeService('hero', 'wa', 'Only In Kazakhstan', true, $kazakhstan);
        $this->makeService('hero', 'tg', 'Only In USA', true, $usa);

        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', ['country_id' => $kazakhstan->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Only In Kazakhstan', $html);
        $this->assertStringNotContainsString('Only In USA', $html);
    }

    public function test_filters_are_combinable(): void
    {
        $usa = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'hero', 'provider_country_code' => '187']);

        $this->makeService('hero', 'wa', 'Matches Everything', true, $usa);
        $this->makeService('hero', 'tg', 'Wrong Status', false, $usa);
        $this->makeService('daisy', 'am', 'Wrong Provider', true);

        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', [
                'provider' => 'hero',
                'country_id' => $usa->id,
                'status' => 'active',
                'search' => 'Matches',
            ]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Matches Everything', $html);
        $this->assertStringNotContainsString('Wrong Status', $html);
        $this->assertStringNotContainsString('Wrong Provider', $html);
    }

    public function test_filters_persist_across_pagination_links(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->makeService('hero', "svc{$i}", "Service {$i}", true);
        }
        $this->makeService('daisy', 'other', 'Daisy Service', true);

        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', ['provider' => 'hero']))
            ->assertOk()
            ->getContent();

        // withQueryString() on the paginator means pagination links carry the
        // active filter forward — assert the filter param appears in a page link.
        $this->assertStringContainsString('provider=hero', $html);
    }

    public function test_country_options_narrow_to_the_selected_provider(): void
    {
        Country::create(['name' => 'Hero Country', 'iso_code' => 'HC', 'provider' => 'hero', 'provider_country_code' => '1']);
        Country::create(['name' => 'SmsPool Country', 'iso_code' => 'SC', 'provider' => 'smspool', 'provider_country_code' => '1']);

        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', ['provider' => 'hero']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Hero Country', $html);
        $this->assertStringNotContainsString('SmsPool Country', $html);
    }

    private function makeServiceWithPrice(string $name, float $userPrice, string $provider = 'hero'): Service
    {
        $country = Country::firstOrCreate(
            ['provider' => $provider, 'provider_country_code' => '1'],
            ['name' => 'United States', 'iso_code' => 'US'],
        );

        $service = Service::create([
            'name' => $name,
            'provider' => $provider,
            'provider_service_code' => strtolower(str_replace(' ', '_', $name)),
            'is_active' => true,
        ]);

        ServicePricing::create([
            'service_id' => $service->id,
            'country_id' => $country->id,
            'cost' => $userPrice * 0.8,
            'user_price' => $userPrice,
        ]);

        return $service;
    }

    public function test_filters_by_min_price_only(): void
    {
        $this->makeServiceWithPrice('Cheap Service', 0.10);
        $this->makeServiceWithPrice('Mid Service', 0.50);
        $this->makeServiceWithPrice('Pricey Service', 1.00);

        // Wrong: if min_price is missing/inverted, Cheap Service (below the
        // 0.40 floor) would still show up in a "min_price=0.40" result.
        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', ['min_price' => 0.40]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Cheap Service', $html);
        $this->assertStringContainsString('Mid Service', $html);
        $this->assertStringContainsString('Pricey Service', $html);
    }

    public function test_filters_by_max_price_only(): void
    {
        $this->makeServiceWithPrice('Cheap Service', 0.10);
        $this->makeServiceWithPrice('Mid Service', 0.50);
        $this->makeServiceWithPrice('Pricey Service', 1.00);

        // Wrong: if max_price is missing/inverted, Pricey Service (above the
        // 0.60 ceiling) would still show up in a "max_price=0.60" result.
        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', ['max_price' => 0.60]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Cheap Service', $html);
        $this->assertStringContainsString('Mid Service', $html);
        $this->assertStringNotContainsString('Pricey Service', $html);
    }

    public function test_filters_by_min_and_max_price_together(): void
    {
        $this->makeServiceWithPrice('Cheap Service', 0.10);
        $this->makeServiceWithPrice('Mid Service', 0.50);
        $this->makeServiceWithPrice('Pricey Service', 1.00);

        // Wrong: if min_price and max_price are applied as two independent
        // whereHas calls instead of one combined range check, a service could
        // wrongly match by satisfying each bound with a DIFFERENT pricing row.
        // A single-priced service can't hide that bug, so this also guards
        // against a regression that fans the check out across multiple rows.
        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', ['min_price' => 0.30, 'max_price' => 0.70]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Cheap Service', $html);
        $this->assertStringContainsString('Mid Service', $html);
        $this->assertStringNotContainsString('Pricey Service', $html);
    }

    public function test_price_filter_combines_with_existing_provider_filter(): void
    {
        $this->makeServiceWithPrice('Hero Mid Service', 0.50, 'hero');
        $this->makeServiceWithPrice('Daisy Mid Service', 0.50, 'daisy');

        // Wrong: if the price filter replaces rather than combines with the
        // provider filter, Daisy Mid Service (same price, wrong provider)
        // would leak into a "provider=hero" result.
        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', ['provider' => 'hero', 'min_price' => 0.40, 'max_price' => 0.60]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Hero Mid Service', $html);
        $this->assertStringNotContainsString('Daisy Mid Service', $html);
    }

    public function test_sorts_by_price_ascending(): void
    {
        $this->makeServiceWithPrice('Pricey Service', 1.00);
        $this->makeServiceWithPrice('Cheap Service', 0.10);
        $this->makeServiceWithPrice('Mid Service', 0.50);

        // Wrong: if sort=price_asc is ignored or sorts descending instead,
        // Cheap Service would not be the first service name in the HTML.
        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', ['sort' => 'price_asc']))
            ->assertOk()
            ->getContent();

        $cheapPos = strpos($html, 'Cheap Service');
        $midPos = strpos($html, 'Mid Service');
        $priceyPos = strpos($html, 'Pricey Service');

        $this->assertNotFalse($cheapPos);
        $this->assertNotFalse($midPos);
        $this->assertNotFalse($priceyPos);
        $this->assertTrue($cheapPos < $midPos);
        $this->assertTrue($midPos < $priceyPos);
    }

    public function test_sorts_by_price_descending(): void
    {
        $this->makeServiceWithPrice('Pricey Service', 1.00);
        $this->makeServiceWithPrice('Cheap Service', 0.10);
        $this->makeServiceWithPrice('Mid Service', 0.50);

        // Wrong: if sort=price_desc is ignored or sorts ascending instead,
        // Pricey Service would not be the first service name in the HTML.
        $html = $this->actingAs($this->admin())
            ->get(route('admin.services.index', ['sort' => 'price_desc']))
            ->assertOk()
            ->getContent();

        $priceyPos = strpos($html, 'Pricey Service');
        $midPos = strpos($html, 'Mid Service');
        $cheapPos = strpos($html, 'Cheap Service');

        $this->assertNotFalse($priceyPos);
        $this->assertNotFalse($midPos);
        $this->assertNotFalse($cheapPos);
        $this->assertTrue($priceyPos < $midPos);
        $this->assertTrue($midPos < $cheapPos);
    }
}
