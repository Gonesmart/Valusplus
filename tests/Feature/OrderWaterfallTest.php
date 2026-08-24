<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\TransactionType;
use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\NoProviderAvailableException;
use App\Models\CanonicalService;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\Setting;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Increment 3: OrderService::purchaseCheapest, the protect-margin waterfall.
 * Charge one quoted price, fulfil from the cheapest in-stock provider, fall
 * through the eligible ones cheapest-first, refund exactly once if all fail.
 *
 * All offers here are smspool rows (different services/costs under one
 * canonical) so the provider HTTP shape is a single, simple JSON contract; a
 * fake SEQUENCE drives which attempt succeeds. What's under test is the money
 * mechanics (single debit, fall-through, eligibility, refund-once), not the
 * per-provider request dialects (covered elsewhere).
 */
class OrderWaterfallTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, array{cost: float, user_price: float, code: string}>  $offers
     */
    private function canonicalWithOffers(array $offers): CanonicalService
    {
        $canonical = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $country = Country::create([
            'name' => 'United States', 'iso_code' => 'US',
            'provider' => 'smspool', 'provider_country_code' => '1', 'is_active' => true,
        ]);

        foreach ($offers as $o) {
            $service = Service::create([
                'name' => 'WhatsApp', 'canonical_service_id' => $canonical->id,
                'provider' => 'smspool', 'provider_service_code' => $o['code'], 'is_active' => true,
            ]);
            ServicePricing::create([
                'service_id' => $service->id, 'country_id' => $country->id,
                'cost' => $o['cost'], 'user_price' => $o['user_price'],
            ]);
        }

        return $canonical;
    }

    private function smspoolSuccess(int $orderId): array
    {
        return [
            'success' => 1, 'number' => 15551234567, 'phonenumber' => '15551234567',
            'order_id' => $orderId, 'expires_in' => 600, 'cost' => 0.30, 'message' => 'ok',
        ];
    }

    private function smspoolOutOfStock(): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response(['success' => 0, 'message' => 'Out of stock'], 422);
    }

    private function buy(User $user, CanonicalService $canonical): Order
    {
        return app(OrderService::class)->purchaseCheapest($user, $canonical, 'United States');
    }

    public function test_buys_from_the_cheapest_provider_and_does_not_touch_pricier_ones(): void
    {
        $canonical = $this->canonicalWithOffers([
            ['cost' => 0.30, 'user_price' => 0.50, 'code' => 'cheap'],
            ['cost' => 0.60, 'user_price' => 0.90, 'code' => 'dear'],
        ]);
        $user = User::factory()->create(['balance' => 10]);

        Http::preventStrayRequests();
        Http::fake(['api.smspool.net/purchase/sms' => Http::response($this->smspoolSuccess(555))]);

        $order = $this->buy($user, $canonical);

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame('0.3000', (string) $order->cost);
        $this->assertSame('0.5000', (string) $order->user_price);   // quoted = cheapest markup
        $this->assertSame('0.2000', (string) $order->profit);
        $this->assertSame('9.5000', (string) $user->fresh()->balance);
        // Only ONE provider call: the cheapest succeeded, the pricier is untouched.
        Http::assertSentCount(1);
    }

    public function test_falls_through_to_the_next_eligible_provider_and_still_charges_the_quoted_price(): void
    {
        // Cheapest markup is 100%, so the quoted price is 0.60 and the 0.50
        // fallback still clears it (profit 0.10).
        $canonical = $this->canonicalWithOffers([
            ['cost' => 0.30, 'user_price' => 0.60, 'code' => 'cheap'],
            ['cost' => 0.50, 'user_price' => 0.80, 'code' => 'mid'],
        ]);
        $user = User::factory()->create(['balance' => 10]);

        Http::preventStrayRequests();
        // First attempt (cheapest) out of stock, second attempt succeeds.
        Http::fake(['api.smspool.net/purchase/sms' => Http::sequence()
            ->push(['success' => 0, 'message' => 'Out of stock'], 422)
            ->push($this->smspoolSuccess(777)),
        ]);

        $order = $this->buy($user, $canonical);

        // Fulfilled by the 0.50 provider, but the customer is still charged the
        // quoted 0.60; profit is against the fulfilling provider's own cost.
        $this->assertSame('0.5000', (string) $order->cost);
        $this->assertSame('0.6000', (string) $order->user_price);
        $this->assertSame('0.1000', (string) $order->profit);
        // Charged exactly once (0.60), never double-debited across the retries.
        $this->assertSame('9.4000', (string) $user->fresh()->balance);
        $this->assertSame(1, $user->transactions()->where('type', TransactionType::Purchase)->count());
        $this->assertSame(0, $user->transactions()->where('type', TransactionType::Refund)->count());
        Http::assertSentCount(2);
    }

    public function test_skips_a_provider_that_would_sell_at_a_loss(): void
    {
        // Quoted price is 0.35 (tiny markup). The 0.50 fallback would be a loss,
        // so it's ineligible. The cheapest is out of stock, so the whole buy
        // fails WITHOUT ever attempting the loss-making provider.
        $canonical = $this->canonicalWithOffers([
            ['cost' => 0.30, 'user_price' => 0.35, 'code' => 'cheap'],
            ['cost' => 0.50, 'user_price' => 0.70, 'code' => 'loss'],
        ]);
        $user = User::factory()->create(['balance' => 10]);

        Http::preventStrayRequests();
        Http::fake(['api.smspool.net/purchase/sms' => $this->smspoolOutOfStock()]);

        try {
            $this->buy($user, $canonical);
            $this->fail('Expected NoProviderAvailableException.');
        } catch (NoProviderAvailableException) {
            // expected
        }

        // Only the cheapest (eligible) provider was attempted; the loss-maker was skipped.
        Http::assertSentCount(1);
        $this->assertSame(0, Order::count());
        // Debited then refunded, net zero.
        $this->assertSame('10.0000', (string) $user->fresh()->balance);
        $this->assertSame(1, $user->transactions()->where('type', TransactionType::Purchase)->count());
        $this->assertSame(1, $user->transactions()->where('type', TransactionType::Refund)->count());
    }

    public function test_minimum_profit_floor_skips_a_thin_margin_fallback(): void
    {
        // Floor = ₦250 at ₦1000/$ => $0.25 minimum profit. Quoted price is 0.60
        // (cheapest markup). The 0.50 fallback would net only 0.10 (< 0.25), so
        // it's now ineligible; with the cheapest out of stock the buy fails
        // rather than fulfilling at a thin margin.
        Setting::set('usd_ngn_rate', '1000');
        Setting::set('min_profit_ngn', '250');

        $canonical = $this->canonicalWithOffers([
            ['cost' => 0.30, 'user_price' => 0.60, 'code' => 'cheap'],
            ['cost' => 0.50, 'user_price' => 0.80, 'code' => 'thin'],
        ]);
        $user = User::factory()->create(['balance' => 10]);

        Http::preventStrayRequests();
        Http::fake(['api.smspool.net/purchase/sms' => $this->smspoolOutOfStock()]);

        try {
            $this->buy($user, $canonical);
            $this->fail('Expected NoProviderAvailableException.');
        } catch (NoProviderAvailableException) {
            // expected
        }

        // Only the cheapest (eligible) was attempted; the thin-margin one skipped.
        Http::assertSentCount(1);
        $this->assertSame(0, Order::count());
        $this->assertSame('10.0000', (string) $user->fresh()->balance);
        $this->assertSame(1, $user->transactions()->where('type', TransactionType::Refund)->count());
    }

    public function test_minimum_profit_floor_above_markup_fails_without_debiting(): void
    {
        // Floor $0.40 > the cheapest's 0.30 margin: nothing qualifies, so the buy
        // is refused BEFORE any debit or provider call.
        Setting::set('usd_ngn_rate', '1000');
        Setting::set('min_profit_ngn', '400');

        $canonical = $this->canonicalWithOffers([
            ['cost' => 0.30, 'user_price' => 0.60, 'code' => 'cheap'],
        ]);
        $user = User::factory()->create(['balance' => 10]);

        Http::preventStrayRequests();

        try {
            $this->buy($user, $canonical);
            $this->fail('Expected NoProviderAvailableException.');
        } catch (NoProviderAvailableException) {
            // expected
        }

        Http::assertNothingSent();
        $this->assertSame('10.0000', (string) $user->fresh()->balance);
        $this->assertSame(0, $user->transactions()->count());
    }

    public function test_refunds_once_and_throws_when_every_eligible_provider_fails(): void
    {
        $canonical = $this->canonicalWithOffers([
            ['cost' => 0.30, 'user_price' => 0.60, 'code' => 'a'],
            ['cost' => 0.40, 'user_price' => 0.55, 'code' => 'b'],
        ]);
        $user = User::factory()->create(['balance' => 10]);

        Http::preventStrayRequests();
        Http::fake(['api.smspool.net/purchase/sms' => $this->smspoolOutOfStock()]);

        try {
            $this->buy($user, $canonical);
            $this->fail('Expected NoProviderAvailableException.');
        } catch (NoProviderAvailableException) {
            // expected
        }

        // Both eligible providers attempted, then a single refund.
        Http::assertSentCount(2);
        $this->assertSame(0, Order::count());
        $this->assertSame('10.0000', (string) $user->fresh()->balance);
        $this->assertSame(1, $user->transactions()->where('type', TransactionType::Refund)->count());

        // Each failed attempt is recorded for the admin diagnostics panel.
        $this->assertNotEmpty(\App\Support\ProviderFailureLog::recent());
    }

    public function test_a_low_balance_failure_flags_the_provider_out_of_funds(): void
    {
        // A provider that rejects a rent for lack of funds (Get A Text throws a
        // plain message, no sentinel) must still be flagged empty, so it is
        // excluded from the NEXT quote and new orders reroute to a funded one.
        $canonical = $this->canonicalWithOffers([
            ['cost' => 0.30, 'user_price' => 0.60, 'code' => 'a'],
        ]);
        $user = User::factory()->create(['balance' => 10]);

        Http::preventStrayRequests();
        Http::fake(['api.smspool.net/purchase/sms' => Http::response(['success' => 0, 'message' => 'Insufficient balance to complete this order'], 422)]);

        try {
            $this->buy($user, $canonical);
            $this->fail('Expected NoProviderAvailableException.');
        } catch (NoProviderAvailableException) {
            // expected
        }

        $this->assertTrue(\App\Support\ProviderBalanceAlert::isEmpty('smspool'));
        // Refunded, and the reason is recorded as a funds problem.
        $this->assertSame('10.0000', (string) $user->fresh()->balance);
        $this->assertSame('NO_MONEY', \App\Support\ProviderFailureLog::recent()[0]['sentinel']);
    }

    public function test_throws_without_debiting_when_no_offer_exists(): void
    {
        $canonical = CanonicalService::create(['name' => 'WhatsApp', 'slug' => 'whatsapp']);
        $user = User::factory()->create(['balance' => 10]);

        Http::preventStrayRequests();

        try {
            $this->buy($user, $canonical);
            $this->fail('Expected NoProviderAvailableException.');
        } catch (NoProviderAvailableException) {
            // expected
        }

        Http::assertNothingSent();
        $this->assertSame('10.0000', (string) $user->fresh()->balance);
        $this->assertSame(0, $user->transactions()->count());
    }

    public function test_insufficient_balance_is_raised_before_any_provider_call(): void
    {
        $canonical = $this->canonicalWithOffers([
            ['cost' => 0.30, 'user_price' => 0.50, 'code' => 'cheap'],
        ]);
        $user = User::factory()->create(['balance' => 0]);

        Http::preventStrayRequests();

        try {
            $this->buy($user, $canonical);
            $this->fail('Expected InsufficientBalanceException.');
        } catch (InsufficientBalanceException) {
            // expected
        }

        Http::assertNothingSent();
        $this->assertSame(0, Order::count());
    }
}
