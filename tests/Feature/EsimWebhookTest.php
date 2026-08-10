<?php

namespace Tests\Feature;

use App\Enums\EsimOrderStatus;
use App\Models\EsimOrder;
use App\Models\EsimPlan;
use App\Models\EsimWebhookEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * eSIM webhooks are triggers only: the handler logs the event, then re-verifies
 * the real state via our own provider call before completing an order. Covers
 * the ORDER_STATUS completion path, idempotent replay, and the unknown-order
 * case. Exercised against the real eSIM Access adapter with Http::fake.
 */
class EsimWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['esim.esim_access.enabled' => true]);
    }

    private function provisioningOrder(User $user): EsimOrder
    {
        $plan = EsimPlan::create([
            'provider' => 'esim_access', 'provider_plan_code' => 'ac_1', 'name' => 'US 1GB',
            'provider_cost' => 2, 'customer_price' => 3, 'is_active' => true,
        ]);

        return EsimOrder::create([
            'user_id' => $user->id, 'provider' => 'esim_access', 'transaction_id' => 'tx_wh',
            'provider_order_ref' => 'AC-ORDER-1', 'esim_plan_id' => $plan->id,
            'amount_paid' => 3, 'provider_cost' => 2, 'profit' => 1, 'status' => EsimOrderStatus::Provisioning,
        ]);
    }

    public function test_order_status_webhook_completes_the_order_after_reverify(): void
    {
        // The webhook payload is NOT trusted; the handler re-queries the
        // provider (esim/query) which returns the ready profile.
        Http::fake([
            '*/api/v1/open/esim/query' => Http::response(['success' => true, 'obj' => ['esimList' => [[
                'iccid' => '8910000000000000001', 'ac' => 'LPA:1$smdp$X', 'esimStatus' => 'RELEASED',
            ]]]]),
        ]);

        $order = $this->provisioningOrder(User::factory()->create());

        $this->postJson(route('webhooks.esim-access'), [
            'notifyType' => 'ORDER_STATUS',
            'orderNo' => 'AC-ORDER-1',
            'transactionId' => 'tx_wh',
            'orderStatus' => 'GOT_RESOURCE',
        ])->assertOk();

        $this->assertSame(EsimOrderStatus::Completed, $order->fresh()->status);
        $this->assertSame('8910000000000000001', $order->fresh()->profile->iccid);
        $this->assertTrue(EsimWebhookEvent::first()->processed);
    }

    public function test_replayed_webhook_is_idempotent(): void
    {
        Http::fake([
            '*/api/v1/open/esim/query' => Http::response(['success' => true, 'obj' => ['esimList' => [[
                'iccid' => '8910000000000000002', 'ac' => 'LPA:1$smdp$Y', 'esimStatus' => 'RELEASED',
            ]]]]),
        ]);

        $order = $this->provisioningOrder(User::factory()->create());
        $payload = ['notifyType' => 'ORDER_STATUS', 'orderNo' => 'AC-ORDER-1', 'transactionId' => 'tx_wh'];

        $this->postJson(route('webhooks.esim-access'), $payload)->assertOk();
        $this->postJson(route('webhooks.esim-access'), $payload)->assertOk()->assertJson(['status' => 'duplicate']);

        // Only one event row, order completed exactly once.
        $this->assertSame(1, EsimWebhookEvent::count());
        $this->assertSame(EsimOrderStatus::Completed, $order->fresh()->status);
    }

    public function test_webhook_for_unknown_order_is_ignored(): void
    {
        $this->postJson(route('webhooks.esim-access'), [
            'notifyType' => 'ORDER_STATUS', 'orderNo' => 'NOPE', 'transactionId' => 'missing',
        ])->assertOk()->assertJson(['status' => 'ignored']);
    }
}
