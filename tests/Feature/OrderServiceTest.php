<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\TransactionType;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class OrderServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_number_debits_wallet_creates_order_and_links_transaction(): void
    {
        [$service, $country] = $this->makeSmsPoolOrderable(cost: 1.00, userPrice: 1.50);
        $user = User::factory()->create(['balance' => 10]);

        Http::fake([
            'api.smspool.net/purchase/sms' => Http::response([
                'success' => 1,
                'number' => 15551234567,
                'phonenumber' => '15551234567',
                'order_id' => 555,
                'expires_in' => 600,
                'cost' => 1.00,
                'message' => 'ok',
            ]),
        ]);

        $order = $this->orderService()->purchaseNumber($user, $service, $country);

        $this->assertSame('8.5000', $user->fresh()->balance);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame('555', $order->provider_order_id);
        $this->assertSame('15551234567', $order->phone_number);
        $this->assertSame('1.0000', (string) $order->cost);
        $this->assertSame('1.5000', (string) $order->user_price);
        $this->assertSame('0.5000', (string) $order->profit);

        $purchaseTxn = $user->transactions()->where('type', TransactionType::Purchase)->sole();
        $this->assertTrue($purchaseTxn->reference->is($order));
    }

    public function test_purchase_number_refunds_immediately_when_provider_call_fails(): void
    {
        [$service, $country] = $this->makeSmsPoolOrderable(cost: 1.00, userPrice: 1.50);
        $user = User::factory()->create(['balance' => 10]);

        Http::fake([
            'api.smspool.net/purchase/sms' => Http::response([
                'success' => 0,
                'message' => 'Out of stock',
            ], 422),
        ]);

        try {
            $this->orderService()->purchaseNumber($user, $service, $country);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertSame('10.0000', $user->fresh()->balance);
        $this->assertSame(0, Order::count());
        $purchaseTxn = $user->transactions()->where('type', TransactionType::Purchase)->sole();
        $refundTxn = $user->transactions()->where('type', TransactionType::Refund)->sole();

        // No Order ever existed for this failed purchase, so, unlike every
        // other refund path, this one references the debit Transaction
        // instead of an Order. Documented in OrderService; asserted here so
        // a reconciliation query relying on this can't regress silently.
        $this->assertTrue($refundTxn->reference->is($purchaseTxn));
    }

    public function test_purchase_number_injects_max_price_for_daisy_using_the_configured_buffer(): void
    {
        [$service, $country] = $this->makeDaisyOrderable(cost: 0.40, userPrice: 0.55);
        $user = User::factory()->create(['balance' => 10]);

        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(
                'ACCESS_NUMBER:999999:13476711222',
                200,
                ['X-Price' => '0.40'],
            ),
        ]);

        $this->orderService()->purchaseNumber($user, $service, $country);

        // Default buffer is 25% (no Setting row seeded in this test), cost 0.40 -> 0.50.
        Http::assertSent(fn ($request) => $request['action'] === 'getNumber'
            && (float) $request['max_price'] === 0.50);
    }

    public function test_purchase_number_does_not_send_max_price_for_smspool(): void
    {
        [$service, $country] = $this->makeSmsPoolOrderable(cost: 1.00, userPrice: 1.50);
        $user = User::factory()->create(['balance' => 10]);

        Http::fake([
            'api.smspool.net/purchase/sms' => Http::response([
                'success' => 1,
                'phonenumber' => '15551234567',
                'order_id' => 555,
                'expires_in' => 600,
                'cost' => 1.00,
                'message' => 'ok',
            ]),
        ]);

        $this->orderService()->purchaseNumber($user, $service, $country);

        // requires_max_price isn't set for smspool, existing call shape is untouched.
        Http::assertSent(fn ($request) => ! isset($request['max_price']));
    }

    public function test_purchase_number_rejects_mismatched_service_and_country_providers(): void
    {
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => '5']);
        $country = Country::create(['name' => 'United States', 'provider' => 'getatext', 'provider_country_code' => 'US']);
        $user = User::factory()->create(['balance' => 10]);

        $this->expectException(InvalidArgumentException::class);

        $this->orderService()->purchaseNumber($user, $service, $country);
    }

    public function test_check_order_status_marks_completed_and_stores_code(): void
    {
        $order = $this->makePendingSmsPoolOrder();

        Http::fake([
            'api.smspool.net/sms/check' => Http::response([
                'status' => 3,
                'sms' => '123456',
                'full_sms' => 'Your code is 123456',
            ]),
        ]);

        $updated = $this->orderService()->checkOrderStatus($order);

        $this->assertSame(OrderStatus::Completed, $updated->status);
        $this->assertSame('123456', $updated->code);
    }

    public function test_check_order_status_refunds_on_provider_refunded(): void
    {
        $order = $this->makePendingSmsPoolOrder();

        Http::fake([
            'api.smspool.net/sms/check' => Http::response(['status' => 6, 'message' => 'refunded']),
        ]);

        $updated = $this->orderService()->checkOrderStatus($order);

        $this->assertSame(OrderStatus::Refunded, $updated->status);
        $this->assertTrue($updated->refund_processed);
        $this->assertSame('10.0000', $order->user->fresh()->balance);

        // SMSPool's status 6 explicitly confirms the provider refunded us, // cost recovered, so this order nets to zero, not a loss.
        $this->assertTrue($updated->provider_refunded);
        $this->assertSame('1.0000', (string) $updated->provider_refund_amount);
        $this->assertSame('0.0000', (string) $updated->profit);
    }

    public function test_check_order_status_refunds_on_cancelled(): void
    {
        $order = $this->makePendingGetATextOrder();

        Http::fake([
            'getatext.com/api/v1/rental-status' => Http::response([
                'id' => 'abc123',
                'status' => 'cancelled',
                'code' => null,
            ]),
        ]);

        $updated = $this->orderService()->checkOrderStatus($order);

        $this->assertSame(OrderStatus::Cancelled, $updated->status);
        $this->assertTrue($updated->refund_processed);
        $this->assertSame('10.0000', $order->user->fresh()->balance);

        // Get A Text's cancellation response doesn't confirm a provider-side
        // refund, so provider_refunded stays false (audit trail only).
        $this->assertFalse($updated->provider_refunded);
        $this->assertNull($updated->provider_refund_amount);
        // Refunded rentals keep no profit and record no loss (profit is only
        // ever realised on completed sales); provider_refunded is still tracked
        // for the audit trail but no longer drives any profit figure.
        $this->assertSame('0.0000', (string) $updated->profit);
    }

    public function test_check_order_status_refunds_on_expiry_when_still_pending(): void
    {
        $order = $this->makePendingSmsPoolOrder(expiresAt: now()->subMinute());

        Http::fake([
            'api.smspool.net/sms/check' => Http::response(['status' => 1, 'sms' => null, 'full_sms' => null]),
        ]);

        $updated = $this->orderService()->checkOrderStatus($order);

        $this->assertSame(OrderStatus::Expired, $updated->status);
        $this->assertTrue($updated->refund_processed);
        $this->assertSame('10.0000', $order->user->fresh()->balance);

        // Expiry (no code, no explicit provider action) never confirms a
        // provider refund either, same "we ate the cost" default as cancel.
        $this->assertFalse($updated->provider_refunded);
        // Refunded rentals keep no profit and record no loss (profit is only
        // ever realised on completed sales); provider_refunded is still tracked
        // for the audit trail but no longer drives any profit figure.
        $this->assertSame('0.0000', (string) $updated->profit);
    }

    public function test_check_order_status_is_noop_when_pending_and_not_expired(): void
    {
        $order = $this->makePendingSmsPoolOrder(expiresAt: now()->addMinutes(10));

        Http::fake([
            'api.smspool.net/sms/check' => Http::response(['status' => 1, 'sms' => null, 'full_sms' => null]),
        ]);

        $updated = $this->orderService()->checkOrderStatus($order);

        $this->assertSame(OrderStatus::Pending, $updated->status);
        $this->assertFalse($updated->refund_processed);
        $this->assertSame('8.5000', $order->user->fresh()->balance);
    }

    public function test_cancel_order_refunds_in_full_and_marks_cancelled(): void
    {
        $order = $this->makePendingSmsPoolOrder();

        Http::fake([
            'api.smspool.net/cancel/sms' => Http::response(['success' => 1, 'message' => 'Order cancelled']),
        ]);

        $updated = $this->orderService()->cancelOrder($order, 'Cancelled by customer.');

        $this->assertSame(OrderStatus::Cancelled, $updated->status);
        $this->assertTrue($updated->refund_processed);
        $this->assertSame('10.0000', $order->user->fresh()->balance);
        // cancelled_at (not updated_at) is what the hourly rate limit counts
        // on, must be set the moment this order actually becomes Cancelled.
        $this->assertNotNull($updated->cancelled_at);
        // A successful provider cancel means they took the cost back, // profit nets to 0, not a loss that never happened.
        $this->assertTrue($updated->provider_refunded);
        $this->assertSame('0.0000', (string) $updated->profit);
    }

    /**
     * The load-bearing ordering: the provider's cancel endpoint must actually
     * be called, not skipped in favor of refunding straight away.
     */
    public function test_cancel_order_calls_the_provider_before_refunding(): void
    {
        $order = $this->makePendingSmsPoolOrder();

        Http::fake([
            'api.smspool.net/cancel/sms' => Http::response(['success' => 1, 'message' => 'Order cancelled']),
        ]);

        $this->orderService()->cancelOrder($order, 'Cancelled by customer.');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'cancel/sms')
            && $request['orderid'] === '555');
    }

    public function test_cancel_order_still_refunds_when_provider_cancel_fails(): void
    {
        $order = $this->makePendingSmsPoolOrder();

        Http::fake([
            'api.smspool.net/cancel/sms' => Http::response(['success' => 0, 'message' => 'We could not find this order!']),
        ]);

        $updated = $this->orderService()->cancelOrder($order, 'Cancelled by customer.');

        $this->assertSame(OrderStatus::Cancelled, $updated->status);
        $this->assertTrue($updated->refund_processed);
        $this->assertSame('10.0000', $order->user->fresh()->balance);
        $this->assertFalse($updated->provider_cancelled);
        // The cancel call itself failed, so provider_refunded stays false
        // (audit trail only, no longer a P&L figure).
        $this->assertFalse($updated->provider_refunded);
        // Refunded rentals keep no profit and record no loss (profit is only
        // ever realised on completed sales); provider_refunded is still tracked
        // for the audit trail but no longer drives any profit figure.
        $this->assertSame('0.0000', (string) $updated->profit);
    }

    public function test_cancel_order_is_a_noop_on_an_already_completed_order(): void
    {
        $order = $this->makePendingSmsPoolOrder();
        $order->update(['status' => OrderStatus::Completed, 'code' => '123456']);

        // No Http::fake, a stray provider call here would fail the test via
        // Http::preventStrayRequests(), proving isTerminal() short-circuited.
        $updated = $this->orderService()->cancelOrder($order->fresh(), 'Cancelled by customer.');

        $this->assertSame(OrderStatus::Completed, $updated->status);
        $this->assertFalse($updated->refund_processed);
        $this->assertSame('8.5000', $order->user->fresh()->balance);
    }

    public function test_cancel_order_twice_refunds_only_once(): void
    {
        $order = $this->makePendingSmsPoolOrder();

        Http::fake([
            'api.smspool.net/cancel/sms' => Http::response(['success' => 1, 'message' => 'Order cancelled']),
        ]);

        $this->orderService()->cancelOrder($order, 'first cancel');
        $this->orderService()->cancelOrder($order->fresh(), 'second cancel attempt');

        $this->assertSame('10.0000', $order->user->fresh()->balance);
        $this->assertSame(1, $order->user->transactions()->where('type', TransactionType::Refund)->count());
    }

    /**
     * Expiry (handleStillPending) must follow the same cancel-then-refund
     * ordering as an explicit cancel, a shorter TTL means we could still be
     * holding a live number at expiry, so the provider must be told.
     */
    public function test_check_order_status_cancels_at_provider_before_refunding_on_expiry(): void
    {
        $order = $this->makePendingSmsPoolOrder(expiresAt: now()->subMinute());

        Http::fake([
            'api.smspool.net/sms/check' => Http::response(['status' => 1, 'sms' => null, 'full_sms' => null]),
            'api.smspool.net/cancel/sms' => Http::response(['success' => 1, 'message' => 'Order cancelled']),
        ]);

        $updated = $this->orderService()->checkOrderStatus($order);

        $this->assertSame(OrderStatus::Expired, $updated->status);
        $this->assertTrue($updated->provider_cancelled);
        $this->assertTrue($updated->refund_processed);
        // Expired is not Cancelled, cancelled_at must stay null so it never
        // pollutes the hourly customer-cancel rate limit.
        $this->assertNull($updated->cancelled_at);
        // Deliberate non-inference, pinned: the provider cancel call
        // succeeded (provider_cancelled is true, asserted above), but
        // expiry has no evidence a successful cancel returns the cost, // that evidence exists only for an explicit cancel (Hero's
        // dashboard). providerRefunded must stay false here regardless.
        $this->assertFalse($updated->provider_refunded);
        // Refunded rentals keep no profit and record no loss (profit is only
        // ever realised on completed sales); provider_refunded is still tracked
        // for the audit trail but no longer drives any profit figure.
        $this->assertSame('0.0000', (string) $updated->profit);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'cancel/sms')
            && $request['orderid'] === '555');
    }

    public function test_refund_order_is_idempotent_never_double_refunds(): void
    {
        $order = $this->makePendingSmsPoolOrder();
        $service = $this->orderService();

        $service->refundOrder($order, OrderStatus::Expired, 'first refund');
        $service->refundOrder($order->fresh(), OrderStatus::Expired, 'second refund attempt');

        $this->assertSame('10.0000', $order->user->fresh()->balance);
        $this->assertSame(1, $order->user->transactions()->where('type', TransactionType::Refund)->count());
    }

    private function orderService(): OrderService
    {
        return $this->app->make(OrderService::class);
    }

    /** @return array{0: Service, 1: Country} */
    private function makeSmsPoolOrderable(float $cost, float $userPrice): array
    {
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => '5']);
        $country = Country::create([
            'name' => 'United States',
            'iso_code' => 'US',
            'provider' => 'smspool',
            'provider_country_code' => '1',
        ]);

        ServicePricing::create([
            'service_id' => $service->id,
            'country_id' => $country->id,
            'cost' => $cost,
            'user_price' => $userPrice,
        ]);

        return [$service, $country];
    }

    /** @return array{0: Service, 1: Country} */
    private function makeDaisyOrderable(float $cost, float $userPrice): array
    {
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'daisy', 'provider_service_code' => 'ds']);
        $country = Country::create([
            'name' => 'United States',
            'iso_code' => 'US',
            'provider' => 'daisy',
            'provider_country_code' => 'US',
        ]);

        ServicePricing::create([
            'service_id' => $service->id,
            'country_id' => $country->id,
            'cost' => $cost,
            'user_price' => $userPrice,
        ]);

        return [$service, $country];
    }

    private function makePendingSmsPoolOrder(?\DateTimeInterface $expiresAt = null): Order
    {
        [$service, $country] = $this->makeSmsPoolOrderable(cost: 1.00, userPrice: 1.50);
        $user = User::factory()->create(['balance' => 8.50]); // as if 1.50 was already debited from 10

        return Order::create([
            'user_id' => $user->id,
            'provider' => 'smspool',
            'provider_order_id' => '555',
            'service_id' => $service->id,
            'country_id' => $country->id,
            'phone_number' => '15551234567',
            'cost' => 1.00,
            'user_price' => 1.50,
            'profit' => 0.50,
            'status' => OrderStatus::Pending,
            'expires_at' => $expiresAt ?? now()->addMinutes(10),
            'refund_pending' => false,
            'refund_processed' => false,
            'provider_refunded' => false,
            'provider_refund_amount' => null,
        ]);
    }

    private function makePendingGetATextOrder(?\DateTimeInterface $expiresAt = null): Order
    {
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'getatext', 'provider_service_code' => 'whatsapp']);
        $country = Country::create([
            'name' => 'United States',
            'iso_code' => 'US',
            'provider' => 'getatext',
            'provider_country_code' => 'US',
        ]);

        ServicePricing::create([
            'service_id' => $service->id,
            'country_id' => $country->id,
            'cost' => 1.00,
            'user_price' => 1.50,
        ]);

        $user = User::factory()->create(['balance' => 8.50]);

        return Order::create([
            'user_id' => $user->id,
            'provider' => 'getatext',
            'provider_order_id' => 'abc123',
            'service_id' => $service->id,
            'country_id' => $country->id,
            'phone_number' => '15551234567',
            'cost' => 1.00,
            'user_price' => 1.50,
            'profit' => 0.50,
            'status' => OrderStatus::Pending,
            'expires_at' => $expiresAt ?? now()->addMinutes(10),
            'refund_pending' => false,
            'refund_processed' => false,
            'provider_refunded' => false,
            'provider_refund_amount' => null,
        ]);
    }
}
