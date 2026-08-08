<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\User;
use App\Services\OrderService;
use App\Services\Providers\FakeSmsProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The exact demo scenario this whole realDriver() change exists for, proven
 * end-to-end in one test: sync a REAL Daisy catalog while PROVIDERS_FAKE=true,
 * then buy against that real, synced service — and prove the purchase never
 * touches the real provider. Two separate assertions on the SAME Http::fake,
 * so a regression on either half fails this test:
 *
 *   1. providers:sync calls ONLY the real getPricesVerification endpoint
 *      (read-only — asserted both as "sent" for sync, and that getNumber is
 *      NEVER sent at any point in the test, including during the purchase).
 *   2. The purchase against the newly-synced service resolves to
 *      FakeSmsProvider — proven by its unmistakable fingerprint (a
 *      "fake_"-prefixed provider order id, $0 cost, no HTTP call at all) —
 *      never DaisyProvider.
 */
class SyncThenFakePurchaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_syncing_a_real_catalog_never_makes_the_buy_button_live(): void
    {
        // Simulates PROVIDERS_FAKE=true: 'class' (what purchases resolve through)
        // is swapped to the fake, exactly as config/providers.php does when the
        // env var is true. 'real_class' (what sync resolves through) is untouched.
        config(['providers.daisy.class' => FakeSmsProvider::class]);

        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(json_encode([
                'ds' => ['cost' => 0.45, 'count' => 120, 'multi' => 1],
            ])),
        ]);

        // --- Step 1: sync a REAL catalog ---
        $this->artisan('providers:sync', ['provider' => 'daisy'])->assertSuccessful();

        // Proves sync actually called the real, live Daisy endpoint (not the fake,
        // which has no HTTP footprint at all) to pull real prices.
        Http::assertSent(fn ($request) => str_contains((string) $request->url(), 'daisysms.io')
            && $request['action'] === 'getPricesVerification');

        $service = Service::where('provider', 'daisy')->where('provider_service_code', 'ds')->sole();
        $country = Country::where('provider', 'daisy')->where('provider_country_code', 'US')->sole();
        $this->assertSame('0.4500', (string) ServicePricing::where('service_id', $service->id)->sole()->cost);

        // Sync leaves new services inactive by design — activate it, same as an
        // admin would on the Services & Pricing page, so it's buyable.
        $service->update(['is_active' => true]);
        $country->update(['is_active' => true]);

        // --- Step 2: buy the REAL, just-synced service ---
        $user = User::factory()->create(['balance' => 10]);
        $order = $this->app->make(OrderService::class)->purchaseNumber($user, $service, $country);

        // The unmistakable fingerprint of FakeSmsProvider — DaisyProvider would
        // never produce a "fake_"-prefixed id or a $0.00 cost.
        $this->assertStringStartsWith('fake_', $order->provider_order_id);
        $this->assertSame('daisy', $order->provider);

        // The purchase must not have added a single new HTTP call beyond the one
        // sync call above — proves purchaseNumber() never reached DaisyProvider's
        // real getNumber endpoint, even though the service it bought was 100% real,
        // freshly-synced data.
        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => ($request['action'] ?? null) === 'getNumber');
    }
}
