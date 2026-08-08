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
 * Same trigger-only trust model as ProviderWebhookTest, for Daisy — its webhook
 * payload uses `activationId` (not order_id/orderid/orderId) to identify the order,
 * per the official docs' webhook JSON sample.
 */
class DaisyWebhookTest extends TestCase
{
    use RefreshDatabase;

    private function makePendingDaisyOrder(): Order
    {
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'daisy', 'provider_service_code' => 'ds']);
        $country = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'daisy', 'provider_country_code' => 'US']);
        ServicePricing::create(['service_id' => $service->id, 'country_id' => $country->id, 'cost' => 0.45, 'user_price' => 0.60]);
        $user = User::factory()->create(['balance' => 9.40]);

        return Order::create([
            'user_id' => $user->id, 'provider' => 'daisy', 'provider_order_id' => '308',
            'service_id' => $service->id, 'country_id' => $country->id, 'phone_number' => '13476711222',
            'cost' => 0.45, 'user_price' => 0.60, 'profit' => 0.15, 'status' => OrderStatus::Pending,
            'expires_at' => now()->addMinutes(10), 'refund_pending' => false, 'refund_processed' => false,
            'provider_refunded' => false, 'provider_refund_amount' => null,
        ]);
    }

    public function test_daisy_webhook_reverifies_via_get_status_and_never_trusts_the_payload(): void
    {
        $order = $this->makePendingDaisyOrder();

        // The webhook body claims a code — we must ignore it and re-verify via
        // getStatus regardless of what the payload says.
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response('STATUS_OK:999888'),
        ]);

        $this->postJson(route('webhooks.daisy'), [
            'activationId' => 308,
            'messageId' => 1,
            'service' => 'ds',
            'text' => 'Your sms text',
            'code' => 'a-value-we-must-not-trust',
            'country' => 0,
            'receivedAt' => '2026-07-22 12:00:00',
        ])->assertOk()->assertJson(['status' => 'ok']);

        $order->refresh();
        $this->assertSame(OrderStatus::Completed, $order->status);
        // The stored code came from OUR getStatus call, not the payload's claim.
        $this->assertSame('999888', $order->code);

        $log = WebhookLog::where('source', WebhookSource::Daisy)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertTrue($log->verified);
        $this->assertTrue($log->processed);
    }

    public function test_daisy_webhook_for_unknown_order_is_logged_but_ignored(): void
    {
        Http::fake();

        $this->postJson(route('webhooks.daisy'), ['activationId' => 999999])
            ->assertOk()
            ->assertJson(['status' => 'ignored']);

        $log = WebhookLog::where('source', WebhookSource::Daisy)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertFalse($log->verified);
        Http::assertNothingSent();
    }

    public function test_daisy_webhook_route_is_csrf_exempt(): void
    {
        Http::fake();

        $this->post(route('webhooks.daisy'), ['activationId' => 'nope'])->assertOk();
    }
}
