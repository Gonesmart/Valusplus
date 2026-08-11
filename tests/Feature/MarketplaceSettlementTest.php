<?php

namespace Tests\Feature;

use App\Enums\DisputeStatus;
use App\Enums\InventoryStatus;
use App\Enums\MarketOrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceInventory;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Marketplace\DisputeService;
use App\Services\Marketplace\MarketplaceOrderService;
use App\Services\Marketplace\MarketplaceRefundService;
use App\Services\Marketplace\MarketplaceReleaseService;
use App\Services\Marketplace\PayoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 financials (MASTER §13-17): the buyer-protection release, refunds,
 * disputes, the vendor earnings ledger (derived), tiering, and payouts.
 */
class MarketplaceSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.feature_enabled' => true]);
        Setting::set('usd_ngn_rate', '1000'); // ₦1000 = $1
    }

    private function vendor(): Vendor
    {
        return Vendor::create([
            'user_id' => User::factory()->create()->id, 'display_name' => 'Acme',
            'status' => VendorStatus::Active, 'tier' => VendorTier::Tier1, 'approved_at' => now(),
        ]);
    }

    private function product(Vendor $vendor, float $priceNgn = 5000): MarketplaceProduct
    {
        $category = MarketplaceCategory::firstOrCreate(['slug' => 'vpn'], ['name' => 'VPN', 'is_active' => true]);

        return MarketplaceProduct::create([
            'vendor_id' => $vendor->id, 'category_id' => $category->id, 'name' => 'VPN',
            'slug' => 'vpn-'.uniqid(), 'description' => 'd', 'price_ngn' => $priceNgn, 'status' => 'active',
        ]);
    }

    private function stock(MarketplaceProduct $product, array $creds = []): MarketplaceInventory
    {
        return $product->inventory()->create(array_merge([
            'status' => InventoryStatus::Available, 'username' => 'user1', 'password' => 'secret',
            'rights_attested' => true,
        ], $creds));
    }

    private function boughtOrder(float $priceNgn = 5000): MarketplaceOrder
    {
        $vendor = $this->vendor();
        $product = $this->product($vendor, $priceNgn);
        $this->stock($product);
        $buyer = User::factory()->create(['balance' => 1000]);

        return app(MarketplaceOrderService::class)->purchase($buyer, $product);
    }

    // --- Release ------------------------------------------------------------

    public function test_release_clears_the_hold_only_after_the_window(): void
    {
        $order = $this->boughtOrder(5000); // net ₦4250 at Tier1 15%
        $releaser = app(MarketplaceReleaseService::class);

        // Still inside the window: nothing releases.
        $this->assertSame(0, $releaser->releaseDue());
        $this->assertSame(MarketOrderStatus::Held, $order->fresh()->status);

        // Window elapsed: it releases and the earning becomes available.
        $order->update(['protection_until' => now()->subMinute()]);
        $this->assertSame(1, $releaser->releaseDue());

        $order->refresh();
        $this->assertSame(MarketOrderStatus::Released, $order->status);
        $this->assertNotNull($order->released_at);

        $vendor = $order->vendor->fresh();
        $this->assertEqualsWithDelta(4250.00, $vendor->availableEarningsNgn(), 0.01);
        $this->assertEqualsWithDelta(0.00, $vendor->pendingEarningsNgn(), 0.01);
        $this->assertEqualsWithDelta(5000.00, (float) $vendor->qualifying_sales_ngn, 0.01);
    }

    public function test_release_is_idempotent(): void
    {
        $order = $this->boughtOrder(5000);
        $order->update(['protection_until' => now()->subMinute()]);
        $releaser = app(MarketplaceReleaseService::class);

        $this->assertSame(1, $releaser->releaseDue());
        $this->assertSame(0, $releaser->releaseDue()); // second run releases nothing

        // Qualifying sales counted exactly once.
        $this->assertEqualsWithDelta(5000.00, (float) $order->vendor->fresh()->qualifying_sales_ngn, 0.01);
    }

    public function test_release_skips_an_order_with_an_active_dispute(): void
    {
        $order = $this->boughtOrder(5000);
        $buyer = $order->buyer;

        app(DisputeService::class)->open($order, $buyer, 'account did not work');
        $order->update(['protection_until' => now()->subMinute()]); // window elapsed

        $this->assertSame(0, app(MarketplaceReleaseService::class)->releaseDue());
        $this->assertSame(MarketOrderStatus::Disputed, $order->fresh()->status);
    }

    // --- Refund -------------------------------------------------------------

    public function test_refund_makes_buyer_whole_revokes_access_and_retires_stock(): void
    {
        $order = $this->boughtOrder(5000); // charged $5
        $buyer = $order->buyer;
        $balanceAfterBuy = (float) $buyer->fresh()->balance;

        app(MarketplaceRefundService::class)->refund($order);

        $order->refresh();
        $this->assertSame(MarketOrderStatus::Refunded, $order->status);
        $this->assertTrue((bool) $order->refund_processed);
        $this->assertFalse($order->status->grantsCredentialAccess());
        // Buyer refunded the $5 they paid.
        $this->assertEqualsWithDelta($balanceAfterBuy + 5.00, (float) $buyer->fresh()->balance, 0.0001);
        // Account retired, never resold.
        $this->assertSame(InventoryStatus::Refunded, $order->inventory->fresh()->status);
    }

    public function test_refund_is_idempotent(): void
    {
        $order = $this->boughtOrder(5000);
        $buyer = $order->buyer;

        $service = app(MarketplaceRefundService::class);
        $service->refund($order);
        $balance = (float) $buyer->fresh()->balance;
        $service->refund($order->fresh()); // second call is a no-op

        $this->assertEqualsWithDelta($balance, (float) $buyer->fresh()->balance, 0.0001);
    }

    public function test_refund_after_release_reverses_qualifying_sales(): void
    {
        $order = $this->boughtOrder(5000);
        $order->update(['protection_until' => now()->subMinute()]);
        app(MarketplaceReleaseService::class)->releaseDue();
        $this->assertEqualsWithDelta(5000.00, (float) $order->vendor->fresh()->qualifying_sales_ngn, 0.01);

        app(MarketplaceRefundService::class)->refund($order->fresh());

        $this->assertEqualsWithDelta(0.00, (float) $order->vendor->fresh()->qualifying_sales_ngn, 0.01);
    }

    // --- Disputes -----------------------------------------------------------

    public function test_only_buyer_can_open_a_dispute_inside_the_window(): void
    {
        $order = $this->boughtOrder(5000);
        $service = app(DisputeService::class);

        // A stranger cannot dispute.
        $this->expectException(\InvalidArgumentException::class);
        $service->open($order, User::factory()->create(), 'not mine');
    }

    public function test_dispute_freezes_the_order(): void
    {
        $order = $this->boughtOrder(5000);
        $dispute = app(DisputeService::class)->open($order, $order->buyer, 'no code');

        $this->assertSame(DisputeStatus::Open, $dispute->status);
        $this->assertSame(MarketOrderStatus::Disputed, $order->fresh()->status);
    }

    public function test_resolving_for_vendor_releases_the_order(): void
    {
        $order = $this->boughtOrder(5000);
        $service = app(DisputeService::class);
        $dispute = $service->open($order, $order->buyer, 'x');

        $admin = User::factory()->create();
        $service->resolveForVendor($dispute, $admin);

        $this->assertSame(DisputeStatus::ResolvedRelease, $dispute->fresh()->status);
        $this->assertSame(MarketOrderStatus::Released, $order->fresh()->status);
        $this->assertEqualsWithDelta(4250.00, $order->vendor->fresh()->availableEarningsNgn(), 0.01);
    }

    public function test_resolving_for_buyer_refunds_and_revokes(): void
    {
        $order = $this->boughtOrder(5000);
        $buyer = $order->buyer;
        $balance = (float) $buyer->fresh()->balance;

        $service = app(DisputeService::class);
        $dispute = $service->open($order, $buyer, 'x');
        $service->resolveForBuyer($dispute, User::factory()->create());

        $this->assertSame(DisputeStatus::ResolvedRefund, $dispute->fresh()->status);
        $this->assertSame(MarketOrderStatus::Refunded, $order->fresh()->status);
        $this->assertEqualsWithDelta($balance + 5.00, (float) $buyer->fresh()->balance, 0.0001);
    }

    // --- Payouts ------------------------------------------------------------

    public function test_payout_request_cannot_exceed_available_balance(): void
    {
        $order = $this->boughtOrder(5000);
        $order->update(['protection_until' => now()->subMinute()]);
        app(MarketplaceReleaseService::class)->releaseDue(); // ₦4250 available
        $vendor = $order->vendor->fresh();

        $this->expectException(\RuntimeException::class);
        app(PayoutService::class)->request($vendor, 5000, 'GTB 0123456789');
    }

    public function test_payout_lifecycle_reserves_and_settles(): void
    {
        $order = $this->boughtOrder(5000);
        $order->update(['protection_until' => now()->subMinute()]);
        app(MarketplaceReleaseService::class)->releaseDue();
        $vendor = $order->vendor->fresh();

        $service = app(PayoutService::class);
        $payout = $service->request($vendor, 4000, 'GTB 0123456789');

        // Requested reserves the amount out of available immediately.
        $this->assertSame(PayoutStatus::Requested, $payout->status);
        $this->assertEqualsWithDelta(250.00, $vendor->fresh()->availableEarningsNgn(), 0.01);

        // Paid stays reserved (money is gone); available unchanged.
        $service->markPaid($payout, User::factory()->create());
        $this->assertSame(PayoutStatus::Paid, $payout->fresh()->status);
        $this->assertEqualsWithDelta(250.00, $vendor->fresh()->availableEarningsNgn(), 0.01);
    }

    public function test_rejected_payout_returns_amount_to_available(): void
    {
        $order = $this->boughtOrder(5000);
        $order->update(['protection_until' => now()->subMinute()]);
        app(MarketplaceReleaseService::class)->releaseDue();
        $vendor = $order->vendor->fresh();

        $service = app(PayoutService::class);
        $payout = $service->request($vendor, 4000, 'GTB');
        $service->reject($payout, User::factory()->create(), 'bad details');

        $this->assertSame(PayoutStatus::Rejected, $payout->fresh()->status);
        // Full ₦4250 available again.
        $this->assertEqualsWithDelta(4250.00, $vendor->fresh()->availableEarningsNgn(), 0.01);
    }

    // --- Tiering ------------------------------------------------------------

    public function test_released_sales_upgrade_the_vendor_tier(): void
    {
        $vendor = $this->vendor();
        $product = $this->product($vendor, 1_000_000); // one ₦1M sale → Tier 2 threshold
        $this->stock($product);
        $buyer = User::factory()->create(['balance' => 100000]);

        $order = app(MarketplaceOrderService::class)->purchase($buyer, $product);
        $order->update(['protection_until' => now()->subMinute()]);
        app(MarketplaceReleaseService::class)->releaseDue();

        $this->assertSame(VendorTier::Tier2, $vendor->fresh()->tier);
    }

    public function test_admin_marketplace_metrics_report_money_and_counts(): void
    {
        $metrics = app(\App\Services\AdminMetrics::class);

        // One held order (₦5000 @ Tier1: ₦750 commission, ₦4250 net).
        $order = $this->boughtOrder(5000);

        // Held: counts toward sales + held, not yet commission.
        $this->assertEqualsWithDelta(5000.00, $metrics->marketplaceSalesNgn(), 0.01);
        $this->assertEqualsWithDelta(4250.00, $metrics->marketplaceHeldNgn(), 0.01);
        $this->assertEqualsWithDelta(0.00, $metrics->marketplaceCommissionEarnedNgn(), 0.01);
        $this->assertSame(1, $metrics->marketplaceOrderCount());

        // Release it: commission is now earned, nothing left held.
        $order->update(['protection_until' => now()->subMinute()]);
        app(MarketplaceReleaseService::class)->releaseDue();

        $this->assertEqualsWithDelta(750.00, $metrics->marketplaceCommissionEarnedNgn(), 0.01);
        $this->assertEqualsWithDelta(0.00, $metrics->marketplaceHeldNgn(), 0.01);
        $this->assertEqualsWithDelta(5000.00, $metrics->marketplaceSalesNgn(), 0.01); // still a delivered sale

        // A payout request shows as pending money + count.
        app(PayoutService::class)->request($order->vendor->fresh(), 1000, 'GTB');
        $this->assertEqualsWithDelta(1000.00, $metrics->marketplacePendingPayoutsNgn(), 0.01);
        $this->assertSame(1, $metrics->marketplacePendingPayoutCount());
    }

    public function test_released_sales_reach_tier_three_threshold(): void
    {
        $vendor = $this->vendor();
        $product = $this->product($vendor, 10_000_000); // ₦10M released → Tier 3
        $this->stock($product);
        $buyer = User::factory()->create(['balance' => 1_000_000]);

        $order = app(MarketplaceOrderService::class)->purchase($buyer, $product);
        $order->update(['protection_until' => now()->subMinute()]);
        app(MarketplaceReleaseService::class)->releaseDue();

        $vendor->refresh();
        $this->assertSame(VendorTier::Tier3, $vendor->tier);
        // Tier 3 keeps 95% (5% fee); nothing further to climb.
        $this->assertNull($vendor->nextTier());
    }
}
