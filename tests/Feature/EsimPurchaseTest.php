<?php

namespace Tests\Feature;

use App\Enums\EsimOrderStatus;
use App\Enums\TransactionType;
use App\Exceptions\EsimUnavailableException;
use App\Models\EsimOrder;
use App\Models\EsimPlan;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Esim\EsimOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The eSIM money engine, exercised through the REAL provider adapters against
 * Http::fake (never a live call, preventStrayRequests guarantees it). Covers
 * the wallet debit/profit, provider-failure refund, insufficient balance, the
 * async provisioning → reconcile path, and idempotent double-refund guard.
 */
class EsimPurchaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        // Enable both real adapters for the test (env-gated off by default).
        config([
            'esim.esim_go.enabled' => true,
            'esim.esim_access.enabled' => true,
            'esim.provisioning_timeout_minutes' => 15,
        ]);

        // Deterministic FX for NGN display assertions elsewhere.
        Setting::set('usd_ngn_rate', '1500');
    }

    private function goPlan(array $overrides = []): EsimPlan
    {
        return EsimPlan::create(array_merge([
            'provider' => 'esim_go',
            'provider_plan_code' => 'esim_1GB_7D_US',
            'name' => 'United States 1GB 7 Days',
            'country_code' => 'US',
            'country_name' => 'United States',
            'data_amount_bytes' => 1_000_000_000,
            'duration_days' => 7,
            'provider_cost' => 2.00,
            'customer_price' => 3.00,
            'supports_topup' => true,
            'is_active' => true,
        ], $overrides));
    }

    public function test_purchase_debits_wallet_and_provisions_profile(): void
    {
        Http::fake([
            '*/orders' => Http::response([
                'orderReference' => 'ORD-123',
                'esims' => [['iccid' => '8944000000000000123']],
            ]),
            '*/esims/assignments*' => Http::response([
                'assignments' => [[
                    'iccid' => '8944000000000000123',
                    'matchingId' => 'MATCH-XYZ',
                    'smdpAddress' => 'smdp.esim-go.com',
                    'state' => 'released',
                ]],
            ]),
        ]);

        $user = User::factory()->create(['balance' => 10.00]);
        $plan = $this->goPlan();

        $order = app(EsimOrderService::class)->purchase($user, $plan);

        $this->assertSame(EsimOrderStatus::Completed, $order->status);
        $this->assertEqualsWithDelta(7.00, (float) $user->fresh()->balance, 0.0001);
        $this->assertEqualsWithDelta(1.00, (float) $order->profit, 0.0001); // 3.00 - 2.00

        $profile = $order->profile;
        $this->assertNotNull($profile);
        $this->assertSame('8944000000000000123', $profile->iccid);
        // Encrypted at rest but readable in-process.
        $this->assertSame('MATCH-XYZ', $profile->activation_code);

        // Exactly one purchase ledger row, linked to the order.
        $this->assertSame(1, Transaction::where('type', TransactionType::Purchase)->count());
        $this->assertSame(EsimOrder::class, Transaction::first()->reference_type);
    }

    public function test_provider_failure_refunds_the_debit(): void
    {
        // eSIM Access: validate is a no-op (ok), so the debit happens, then the
        // order call fails, exercising the debit-then-refund path. (eSIM Go
        // shares one /orders endpoint for validate+transaction, so it can't
        // drive these two branches apart under a single Http::fake.)
        Http::fake([
            '*/api/v1/open/esim/order' => Http::response(['success' => false, 'errorMsg' => 'sold out'], 200),
        ]);

        $user = User::factory()->create(['balance' => 10.00]);
        $plan = $this->goPlan(['provider' => 'esim_access', 'provider_plan_code' => 'AC-FAIL']);

        $this->expectException(EsimUnavailableException::class);

        try {
            app(EsimOrderService::class)->purchase($user, $plan);
        } finally {
            // Debit reversed: balance whole, no order left behind.
            $this->assertEqualsWithDelta(10.00, (float) $user->fresh()->balance, 0.0001);
            $this->assertSame(0, EsimOrder::count());
            $this->assertSame(1, Transaction::where('type', TransactionType::Refund)->count());
        }
    }

    public function test_insufficient_balance_never_calls_the_provider(): void
    {
        // eSIM Access validate is a no-op (no HTTP), so with preventStrayRequests
        // any provider call would fail the test. A too-poor wallet must throw at
        // the debit, before the order call.
        $user = User::factory()->create(['balance' => 1.00]);
        $plan = $this->goPlan(['provider' => 'esim_access', 'provider_plan_code' => 'AC-POOR']);

        $this->expectException(\App\Exceptions\InsufficientBalanceException::class);

        try {
            app(EsimOrderService::class)->purchase($user, $plan);
        } finally {
            $this->assertSame(0, EsimOrder::count());
        }
    }

    public function test_esim_access_async_provisioning_completes_on_reconcile(): void
    {
        // Order accepted (no profile yet), then a status poll returns the ICCID.
        Http::fake([
            '*/api/v1/open/esim/order' => Http::response(['success' => true, 'obj' => ['orderNo' => 'AC-777']]),
            '*/api/v1/open/esim/query' => Http::response([
                'success' => true,
                'obj' => ['esimList' => [[
                    'iccid' => '8910000000000000777',
                    'ac' => 'LPA:1$smdp$AC777',
                    'smDpAddress' => 'smdp.esimaccess.com',
                    'esimStatus' => 'RELEASED',
                    'totalVolume' => 1_000_000_000,
                ]]],
            ]),
        ]);

        $user = User::factory()->create(['balance' => 10.00]);
        $plan = $this->goPlan(['provider' => 'esim_access', 'provider_plan_code' => 'AC-US-1GB']);

        $service = app(EsimOrderService::class);
        $order = $service->purchase($user, $plan);

        // Charged up front, but not yet ready.
        $this->assertSame(EsimOrderStatus::Provisioning, $order->status);
        $this->assertEqualsWithDelta(7.00, (float) $user->fresh()->balance, 0.0001);

        // Reconcile completes it.
        $completed = $service->checkOrderStatus($order->fresh());
        $this->assertSame(EsimOrderStatus::Completed, $completed->status);
        $this->assertSame('8910000000000000777', $completed->profile->iccid);
    }

    public function test_refund_is_idempotent(): void
    {
        Http::fake(['*' => Http::response([])]);

        $user = User::factory()->create(['balance' => 10.00]);
        $order = EsimOrder::create([
            'user_id' => $user->id,
            'provider' => 'esim_go',
            'transaction_id' => 'esim_dup_test',
            'esim_plan_id' => $this->goPlan()->id,
            'amount_paid' => 3.00,
            'provider_cost' => 2.00,
            'profit' => 1.00,
            'status' => EsimOrderStatus::Provisioning,
        ]);

        $service = app(EsimOrderService::class);
        $service->refundOrder($order, EsimOrderStatus::Failed, 'first');
        $service->refundOrder($order->fresh(), EsimOrderStatus::Failed, 'second');

        // Refunded exactly once despite two calls.
        $this->assertSame(1, Transaction::where('type', TransactionType::Refund)->count());
        $this->assertEqualsWithDelta(13.00, (float) $user->fresh()->balance, 0.0001);
    }
}
