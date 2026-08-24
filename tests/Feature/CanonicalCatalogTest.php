<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\CanonicalService;
use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\User;
use App\Services\CanonicalCatalog;
use App\Services\CatalogMapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Increment 1 of the unified catalogue: canonical grouping (CatalogMapper),
 * the cheapest-offer read-model (CanonicalCatalog), and the admin mapping
 * actions. No money or provider API is touched anywhere here.
 */
class CanonicalCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    private function service(string $name, string $provider, string $code): Service
    {
        return Service::create([
            'name' => $name,
            'provider' => $provider,
            'provider_service_code' => $code,
            'is_active' => true,
        ]);
    }

    // --- Normalization + mapping -------------------------------------------

    public function test_slug_collapses_spacing_and_casing(): void
    {
        $this->assertSame('whatsapp', CanonicalService::slugFor('WhatsApp'));
        $this->assertSame('whatsapp', CanonicalService::slugFor('Whats App'));
        $this->assertSame('whatsapp', CanonicalService::slugFor('  whatsapp '));
        $this->assertSame('googlegmail', CanonicalService::slugFor('Google (Gmail)'));
    }

    public function test_auto_map_groups_same_named_services_across_providers_into_one_canonical(): void
    {
        $this->service('WhatsApp', 'smspool', 'wa');
        $this->service('Whats App', 'getatext', 'whatsapp');
        $this->service('Telegram', 'daisy', 'tg');

        $result = app(CatalogMapper::class)->mapAll();

        // WhatsApp + Whats App collapse to one canonical; Telegram is its own.
        $this->assertSame(2, $result['canonicals_created']);
        $this->assertSame(3, $result['services_linked']);
        $this->assertSame(1, CanonicalService::where('slug', 'whatsapp')->count());

        $whatsapp = CanonicalService::where('slug', 'whatsapp')->sole();
        $this->assertSame(2, $whatsapp->services()->count());
    }

    public function test_auto_map_does_not_overwrite_an_existing_link_by_default(): void
    {
        $custom = CanonicalService::create(['name' => 'Messaging', 'slug' => 'messaging']);
        $service = $this->service('WhatsApp', 'smspool', 'wa');
        $service->update(['canonical_service_id' => $custom->id]);

        $result = app(CatalogMapper::class)->mapAll();

        // Already mapped, left alone; no new canonical created for it.
        $this->assertSame(0, $result['services_linked']);
        $this->assertSame($custom->id, $service->fresh()->canonical_service_id);
    }

    public function test_relink_overwrites_existing_links(): void
    {
        $custom = CanonicalService::create(['name' => 'Messaging', 'slug' => 'messaging']);
        $service = $this->service('WhatsApp', 'smspool', 'wa');
        $service->update(['canonical_service_id' => $custom->id]);

        app(CatalogMapper::class)->mapAll(relink: true);

        $this->assertSame('whatsapp', $service->fresh()->canonicalService->slug);
    }

    public function test_map_command_runs_and_reports(): void
    {
        $this->service('WhatsApp', 'smspool', 'wa');

        $this->artisan('catalog:map')
            ->expectsOutputToContain('1 canonical service(s) created')
            ->assertExitCode(0);
    }

    // --- Read-model (cheapest offer) ---------------------------------------

    private function offerRow(CanonicalService $canonical, string $provider, string $iso, float $cost, float $userPrice, bool $serviceActive = true, bool $countryActive = true): ServicePricing
    {
        $service = Service::create([
            'name' => 'WhatsApp', 'canonical_service_id' => $canonical->id,
            'provider' => $provider, 'provider_service_code' => 'wa-'.$provider, 'is_active' => $serviceActive,
        ]);
        $country = Country::create([
            'name' => 'United States', 'iso_code' => $iso,
            'provider' => $provider, 'provider_country_code' => '1', 'is_active' => $countryActive,
        ]);

        return ServicePricing::create([
            'service_id' => $service->id, 'country_id' => $country->id,
            'cost' => $cost, 'user_price' => $userPrice,
        ]);
    }

    public function test_cheapest_offer_picks_the_lowest_cost_active_provider(): void
    {
        // Uses non-backup providers so this exercises pure cost ordering; the
        // Hero-is-US-backup routing is covered by ProviderRoutingTest.
        $c = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $this->offerRow($c, 'smspool', 'US', cost: 0.40, userPrice: 0.50);
        $this->offerRow($c, 'getatext', 'US', cost: 0.30, userPrice: 0.38);   // cheapest cost
        $this->offerRow($c, 'daisy', 'US', cost: 0.60, userPrice: 0.75);

        $offer = app(CanonicalCatalog::class)->cheapestOffer($c, 'United States');

        $this->assertNotNull($offer);
        $this->assertSame('getatext', $offer->provider);
        $this->assertSame(0.30, $offer->cost);
        // Shown price is the cheapest-cost row's precomputed user_price.
        $this->assertSame(0.38, $offer->userPrice);
    }

    public function test_offers_are_sorted_cheapest_first_and_exclude_inactive(): void
    {
        // Active providers here are non-backup, so ordering is pure cost-first;
        // the Hero-is-US-backup routing is covered by ProviderRoutingTest.
        $c = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $this->offerRow($c, 'smspool', 'US', cost: 0.40, userPrice: 0.50);
        $this->offerRow($c, 'getatext', 'US', cost: 0.30, userPrice: 0.38);
        $this->offerRow($c, 'daisy', 'US', cost: 0.20, userPrice: 0.25, serviceActive: false); // inactive service
        $this->offerRow($c, 'hero', 'US', cost: 0.10, userPrice: 0.13, countryActive: false); // inactive country

        $offers = app(CanonicalCatalog::class)->offersFor($c, 'United States');

        $this->assertSame(['getatext', 'smspool'], $offers->pluck('provider')->all());
    }

    public function test_a_provider_out_of_funds_is_excluded_so_a_funded_one_is_quoted(): void
    {
        // getatext is cheapest but broke; smspool is funded. Both non-backup.
        $c = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $this->offerRow($c, 'getatext', 'US', cost: 0.30, userPrice: 0.38);
        $this->offerRow($c, 'smspool', 'US', cost: 0.50, userPrice: 0.63);

        \App\Support\ProviderBalanceAlert::flagEmpty('getatext');

        // The quote reroutes to the funded provider (at its own margin, no loss),
        // instead of the broke cheapest provider setting the price.
        $offer = app(CanonicalCatalog::class)->cheapestOffer($c, 'United States');
        $this->assertSame('smspool', $offer->provider);
        $this->assertSame(['smspool'], app(CanonicalCatalog::class)->offersFor($c, 'United States')->pluck('provider')->all());

        // Funded again (flag cleared by a positive balance check): back as cheapest.
        \App\Support\ProviderBalanceAlert::clear('getatext');
        $this->assertSame('getatext', app(CanonicalCatalog::class)->cheapestOffer($c, 'United States')->provider);
    }

    public function test_cheapest_offer_is_null_when_no_active_provider_offers_it(): void
    {
        $c = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $this->offerRow($c, 'smspool', 'US', cost: 0.40, userPrice: 0.50, serviceActive: false);

        $this->assertNull(app(CanonicalCatalog::class)->cheapestOffer($c, 'United States'));
        // Different country, also nothing.
        $this->assertNull(app(CanonicalCatalog::class)->cheapestOffer($c, 'Atlantis'));
    }

    // --- Admin actions ------------------------------------------------------

    public function test_admin_auto_map_button_maps_the_catalogue(): void
    {
        $this->service('WhatsApp', 'smspool', 'wa');
        $this->service('WhatsApp', 'hero', 'whatsapp');

        $this->actingAs($this->admin())
            ->post(route('admin.services.auto-map'))
            ->assertRedirect(route('admin.services.index'));

        $this->assertSame(1, CanonicalService::where('slug', 'whatsapp')->count());
        $this->assertSame(2, CanonicalService::where('slug', 'whatsapp')->sole()->services()->count());
    }

    public function test_admin_service_edit_page_renders_the_canonical_mapping_control(): void
    {
        CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $service = $this->service('WhatsApp', 'smspool', 'wa');

        $this->actingAs($this->admin())
            ->get(route('admin.services.edit', $service))
            ->assertOk()
            ->assertSee('Canonical service')
            ->assertSee('Or create new from name');
    }

    public function test_admin_remap_creates_a_new_canonical_from_a_typed_name(): void
    {
        $service = $this->service('WA Business', 'smspool', 'wab');

        $this->actingAs($this->admin())
            ->post(route('admin.services.canonical', $service), ['new_canonical_name' => 'WhatsApp'])
            ->assertRedirect(route('admin.services.edit', $service));

        $this->assertSame('whatsapp', $service->fresh()->canonicalService->slug);
    }

    public function test_admin_remap_reuses_an_existing_canonical_for_a_matching_typed_name(): void
    {
        $existing = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $service = $this->service('WA', 'smspool', 'wa');

        $this->actingAs($this->admin())
            ->post(route('admin.services.canonical', $service), ['new_canonical_name' => 'whatsapp']);

        $this->assertSame(1, CanonicalService::count());
        $this->assertSame($existing->id, $service->fresh()->canonical_service_id);
    }

    public function test_admin_remap_can_pick_existing_and_unlink(): void
    {
        $existing = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $service = $this->service('WhatsApp', 'smspool', 'wa');

        // Link to existing via the select.
        $this->actingAs($this->admin())
            ->post(route('admin.services.canonical', $service), ['canonical_service_id' => $existing->id]);
        $this->assertSame($existing->id, $service->fresh()->canonical_service_id);

        // Empty submit unlinks.
        $this->actingAs($this->admin())
            ->post(route('admin.services.canonical', $service), []);
        $this->assertNull($service->fresh()->canonical_service_id);
    }
}
