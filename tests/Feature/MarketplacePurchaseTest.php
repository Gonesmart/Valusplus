<?php

namespace Tests\Feature;

use App\Enums\InventoryStatus;
use App\Enums\MarketOrderStatus;
use App\Enums\TransactionType;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceInventory;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Marketplace\MarketplaceOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The marketplace purchase engine + credential security (MASTER §9-13): atomic
 * allocation, the wallet debit, encryption at rest, and the rule that only the
 * buyer of a completed order can ever see the account credentials.
 */
class MarketplacePurchaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.feature_enabled' => true]);
        Setting::set('usd_ngn_rate', '1000'); // ₦1000 = $1 for clean maths
    }

    private function vendorUser(): Vendor
    {
        $user = User::factory()->create();

        return Vendor::create([
            'user_id' => $user->id, 'display_name' => 'Acme', 'status' => VendorStatus::Active,
            'tier' => VendorTier::Tier1, 'approved_at' => now(),
        ]);
    }

    private function product(Vendor $vendor, array $overrides = []): MarketplaceProduct
    {
        $category = MarketplaceCategory::firstOrCreate(['slug' => 'vpn'], ['name' => 'VPN', 'is_active' => true]);

        return MarketplaceProduct::create(array_merge([
            'vendor_id' => $vendor->id, 'category_id' => $category->id, 'name' => 'Premium VPN',
            'slug' => 'premium-vpn-'.uniqid(), 'description' => 'A VPN account.', 'price_ngn' => 5000,
            'status' => 'active',
        ], $overrides));
    }

    private function stock(MarketplaceProduct $product, array $creds = []): MarketplaceInventory
    {
        return $product->inventory()->create(array_merge([
            'status' => InventoryStatus::Available, 'username' => 'user1', 'password' => 'secretPass123',
            'rights_attested' => true,
        ], $creds));
    }

    public function test_purchase_debits_wallet_allocates_stock_and_holds_the_order(): void
    {
        $vendor = $this->vendorUser();
        $product = $this->product($vendor, ['price_ngn' => 5000]);   // ₦5000 = $5 at rate 1000
        $item = $this->stock($product);
        $buyer = User::factory()->create(['balance' => 10.00]);

        $order = app(MarketplaceOrderService::class)->purchase($buyer, $product);

        // Wallet debited the USD equivalent of the NGN price.
        $this->assertEqualsWithDelta(5.00, (float) $buyer->fresh()->balance, 0.0001);
        // Item allocated to this order, no double-sell possible.
        $this->assertSame(InventoryStatus::Sold, $item->fresh()->status);
        $this->assertSame($order->id, $item->fresh()->order_id);
        // Order is Held with a protection window; Tier 1 = 15% fee.
        $this->assertSame(MarketOrderStatus::Held, $order->status);
        $this->assertEqualsWithDelta(750.00, (float) $order->commission_ngn, 0.01);   // 15% of 5000
        $this->assertEqualsWithDelta(4250.00, (float) $order->vendor_net_ngn, 0.01);
        $this->assertNotNull($order->protection_until);
        // Exactly one purchase ledger row, linked to the order.
        $this->assertSame(1, Transaction::where('type', TransactionType::Purchase)->count());
        $this->assertSame(MarketplaceOrder::class, Transaction::first()->reference_type);
    }

    public function test_two_buyers_never_receive_the_same_account(): void
    {
        $vendor = $this->vendorUser();
        $product = $this->product($vendor, ['price_ngn' => 1000]);
        $a = $this->stock($product, ['username' => 'a']);
        $b = $this->stock($product, ['username' => 'b']);

        $buyer1 = User::factory()->create(['balance' => 10]);
        $buyer2 = User::factory()->create(['balance' => 10]);

        $o1 = app(MarketplaceOrderService::class)->purchase($buyer1, $product);
        $o2 = app(MarketplaceOrderService::class)->purchase($buyer2, $product);

        $this->assertNotSame($o1->inventory_id, $o2->inventory_id);
        $this->assertSame(0, MarketplaceInventory::where('status', InventoryStatus::Available)->count());
    }

    public function test_out_of_stock_purchase_makes_no_debit(): void
    {
        $vendor = $this->vendorUser();
        $product = $this->product($vendor); // no inventory added
        $buyer = User::factory()->create(['balance' => 10]);

        $this->expectException(\App\Exceptions\OutOfStockException::class);

        try {
            app(MarketplaceOrderService::class)->purchase($buyer, $product);
        } finally {
            $this->assertEqualsWithDelta(10.00, (float) $buyer->fresh()->balance, 0.0001);
            $this->assertSame(0, MarketplaceOrder::count());
        }
    }

    public function test_insufficient_balance_leaves_stock_available(): void
    {
        $vendor = $this->vendorUser();
        $product = $this->product($vendor, ['price_ngn' => 5000]); // $5
        $item = $this->stock($product);
        $buyer = User::factory()->create(['balance' => 1.00]);

        $this->expectException(\App\Exceptions\InsufficientBalanceException::class);

        try {
            app(MarketplaceOrderService::class)->purchase($buyer, $product);
        } finally {
            // Atomic rollback: item still available, no order, balance intact.
            $this->assertSame(InventoryStatus::Available, $item->fresh()->status);
            $this->assertSame(0, MarketplaceOrder::count());
            $this->assertEqualsWithDelta(1.00, (float) $buyer->fresh()->balance, 0.0001);
        }
    }

    public function test_credentials_are_encrypted_at_rest(): void
    {
        $vendor = $this->vendorUser();
        $product = $this->product($vendor);
        $item = $this->stock($product, ['password' => 'topSecret!']);

        $raw = DB::table('marketplace_inventory')->where('id', $item->id)->value('password');
        $this->assertNotSame('topSecret!', $raw);            // ciphertext in the DB
        $this->assertSame('topSecret!', $item->fresh()->password); // decrypts in-process
    }

    public function test_only_the_buyer_can_see_the_credentials(): void
    {
        $vendor = $this->vendorUser();
        $product = $this->product($vendor);
        $this->stock($product, ['password' => 'buyerOnlyPass']);
        $buyer = User::factory()->create(['balance' => 10]);

        $order = app(MarketplaceOrderService::class)->purchase($buyer, $product);

        // The buyer sees the credential on their own order page.
        $this->actingAs($buyer)->get(route('marketplace.purchases.show', $order))
            ->assertOk()->assertSee('buyerOnlyPass');

        // A different user cannot even load the order (404, not 403).
        $this->actingAs(User::factory()->create())->get(route('marketplace.purchases.show', $order))
            ->assertNotFound();
    }

    public function test_credentials_never_appear_on_public_product_pages(): void
    {
        $vendor = $this->vendorUser();
        $product = $this->product($vendor);
        $this->stock($product, ['password' => 'neverShownPass']);
        $shopper = User::factory()->create();

        $this->actingAs($shopper)->get(route('marketplace.index'))->assertOk()->assertDontSee('neverShownPass');
        $this->actingAs($shopper)->get(route('marketplace.show', $product))->assertOk()->assertDontSee('neverShownPass');
    }

    public function test_a_refunded_order_no_longer_reveals_credentials(): void
    {
        $vendor = $this->vendorUser();
        $product = $this->product($vendor);
        $this->stock($product, ['password' => 'revokeMe']);
        $buyer = User::factory()->create(['balance' => 10]);

        $order = app(MarketplaceOrderService::class)->purchase($buyer, $product);
        $order->update(['status' => MarketOrderStatus::Refunded]);

        $this->actingAs($buyer)->get(route('marketplace.purchases.show', $order))
            ->assertOk()->assertDontSee('revokeMe');
    }
}
