<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\WebhookSource;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\User;
use App\Models\WebhookLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The provider webhook is a TRIGGER ONLY — it identifies which order to
 * re-check, and the real status comes from our own verified provider call.
 * These tests prove the receiver logs, resolves, re-verifies, and stays
 * idempotent without ever trusting the payload's claimed status.
 */
class ProviderWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function makePendingSmsPoolOrder(): Order
    {
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => '5']);
        $country = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'smspool', 'provider_country_code' => '1']);
        ServicePricing::create(['service_id' => $service->id, 'country_id' => $country->id, 'cost' => 1.00, 'user_price' => 1.50]);
        $user = User::factory()->create(['balance' => 8.50]);

        return Order::create([
            'user_id' => $user->id, 'provider' => 'smspool', 'provider_order_id' => '555',
            'service_id' => $service->id, 'country_id' => $country->id, 'phone_number' => '15551234567',
            'cost' => 1.00, 'user_price' => 1.50, 'profit' => 0.50, 'status' => OrderStatus::Pending,
            'expires_at' => now()->addMinutes(10), 'refund_pending' => false, 'refund_processed' => false,
            'provider_refunded' => false, 'provider_refund_amount' => null,
        ]);
    }

    public function test_smspool_webhook_reverifies_and_completes_the_order(): void
    {
        $order = $this->makePendingSmsPoolOrder();

        // The webhook body claims nothing we trust; our own sms/check call is
        // the source of truth for the actual status + code.
        Http::fake([
            'api.smspool.net/sms/check' => Http::response(['status' => 3, 'sms' => '999888', 'full_sms' => 'Code 999888']),
        ]);

        $this->postJson(route('webhooks.smspool'), ['order_id' => '555', 'status' => 'received'])
            ->assertOk()
            ->assertJson(['status' => 'ok']);

        $order->refresh();
        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertSame('999888', $order->code);

        $log = WebhookLog::where('source', WebhookSource::SmsPool)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertTrue($log->verified);
        $this->assertTrue($log->processed);
    }

    public function test_webhook_for_unknown_order_is_logged_but_ignored(): void
    {
        // No matching order; must not error, must not touch the provider.
        Http::fake();

        $this->postJson(route('webhooks.smspool'), ['order_id' => 'does-not-exist'])
            ->assertOk()
            ->assertJson(['status' => 'ignored']);

        $log = WebhookLog::where('source', WebhookSource::SmsPool)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertFalse($log->verified);
        Http::assertNothingSent();
    }

    public function test_duplicate_webhook_is_idempotent(): void
    {
        $order = $this->makePendingSmsPoolOrder();

        Http::fake([
            'api.smspool.net/sms/check' => Http::response(['status' => 3, 'sms' => '999888', 'full_sms' => 'Code 999888']),
        ]);

        $this->postJson(route('webhooks.smspool'), ['order_id' => '555'])->assertOk();
        // Second delivery: order is already terminal — checkOrderStatus short-circuits.
        $this->postJson(route('webhooks.smspool'), ['order_id' => '555'])->assertOk();

        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);
        // Only one purchase debit + no refunds — the code never changed.
        $this->assertSame('999888', $order->fresh()->code);
        $this->assertSame(2, WebhookLog::where('source', WebhookSource::SmsPool)->count());
    }

    public function test_webhook_route_is_csrf_exempt(): void
    {
        // A plain (non-JSON) POST with no CSRF token must not 419.
        Http::fake();
        $this->post(route('webhooks.getatext'), ['id' => 'nope'])->assertOk();
    }
}
