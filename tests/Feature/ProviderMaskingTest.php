<?php

namespace Tests\Feature;

use App\Models\CanonicalService;
use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CLAUDE.md's non-negotiable rule: customers never see a real supplier name.
 * The storefront is now one unified catalogue (the per-provider tabs were
 * retired); this proves it leaks nothing even with all four real providers
 * offering the same canonical service on the page at once.
 */
class ProviderMaskingTest extends TestCase
{
    use RefreshDatabase;

    private const FORBIDDEN = ['smspool', 'getatext', 'daisy', 'hero', 'daisysms', 'hero-sms'];

    public function test_storefront_never_leaks_a_real_provider_name(): void
    {
        $canonical = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);

        // All four providers offer the same canonical service in the same
        // country, so all four are live on the rendered page at once.
        // Deliberately generic names, must not embed the real provider string,
        // or the test would flag its own fixture data as a "leak".
        foreach (['smspool', 'getatext', 'daisy', 'hero'] as $provider) {
            $service = Service::create([
                'name' => 'WhatsApp', 'canonical_service_id' => $canonical->id,
                'provider' => $provider, 'provider_service_code' => 'svc', 'is_active' => true,
            ]);
            $country = Country::create(['name' => 'Test Country', 'iso_code' => 'US', 'provider' => $provider, 'provider_country_code' => 'C1']);
            ServicePricing::create(['service_id' => $service->id, 'country_id' => $country->id, 'cost' => 0.40, 'user_price' => 0.55]);
        }

        $user = User::factory()->create(['email_verified_at' => now()]);

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        $lowerHtml = strtolower($html);

        foreach (self::FORBIDDEN as $needle) {
            $this->assertStringNotContainsString($needle, $lowerHtml, "Rendered storefront HTML leaked the raw provider string [{$needle}].");
        }

        // The masked item DID render (all four providers folded into one entry),
        // proves this isn't a false negative from an empty page.
        $this->assertStringContainsString('WhatsApp', $html);
        $this->assertStringContainsString('Test Country', $html);
    }
}
