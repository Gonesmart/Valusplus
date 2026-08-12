<?php

namespace Tests\Feature;

use App\Enums\MarketOrderStatus;
use App\Enums\UserRole;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\User;
use App\Models\WholesaleCategory;
use App\Models\WholesaleProduct;
use App\Services\Marketplace\MarketplaceOrderService;
use App\Support\WholesaleSupply;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Wholesale reselling: catalogue sync into staging, admin allowlist + import,
 * and on-demand fulfilment (deliver credentials on purchase, refund on failure).
 * Never a live upstream call, every provider request is faked.
 */
class WholesaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.feature_enabled' => true]);
        Setting::set('usd_ngn_rate', '1000'); // ₦1000 = $1
        Http::preventStrayRequests();
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    private function fakeCatalogue(): void
    {
        Http::fake([
            '*/categories*' => Http::response(['status' => 'success', 'data' => [
                ['category_id' => 1, 'category_name' => 'Facebook Accounts', 'slug' => 'facebook'],
            ]], 200),
            '*/products*' => Http::response(['status' => 'success', 'products' => [
                ['product_id' => 101, 'name' => 'Facebook USA Aged 2022', 'price' => 2500.00, 'stock_count' => 150, 'in_stock' => true, 'min_order' => 1, 'max_order' => 10],
            ]], 200),
        ]);
    }

    private function importedProduct(array $overrides = []): MarketplaceProduct
    {
        $category = MarketplaceCategory::firstOrCreate(['slug' => 'social'], ['name' => 'Social', 'is_active' => true]);

        return MarketplaceProduct::create(array_merge([
            'vendor_id' => WholesaleSupply::vendorId(),
            'category_id' => $category->id,
            'name' => 'Facebook USA', 'slug' => 'fb-'.uniqid(), 'description' => 'FB account',
            'price_ngn' => 2500, 'cost_ngn' => 2000, 'status' => 'active',
            'source' => 'wholesale', 'external_provider' => 'classytee', 'external_id' => '101',
            'external_in_stock' => true, 'external_stock_count' => 150,
        ], $overrides));
    }

    // --- sync ---------------------------------------------------------------

    public function test_sync_populates_staging_read_only(): void
    {
        $this->fakeCatalogue();

        Artisan::call('wholesale:sync', ['provider' => 'classytee', '--all' => true]);

        $this->assertDatabaseHas('wholesale_categories', ['provider' => 'classytee', 'external_id' => '1', 'name' => 'Facebook Accounts']);
        $this->assertDatabaseHas('wholesale_products', ['provider' => 'classytee', 'external_id' => '101', 'cost_ngn' => 2500.00, 'is_imported' => false]);
        // No purchase endpoint is ever hit during a sync.
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/purchase'));
    }

    public function test_sync_preserves_admin_flags(): void
    {
        WholesaleCategory::create(['provider' => 'classytee', 'external_id' => '1', 'name' => 'Old', 'is_allowed' => true]);
        WholesaleProduct::create(['provider' => 'classytee', 'external_id' => '101', 'category_external_id' => '1', 'name' => 'Old', 'cost_ngn' => 1, 'is_excluded' => true]);
        $this->fakeCatalogue();

        Artisan::call('wholesale:sync', ['provider' => 'classytee', '--all' => true]);

        // Catalogue data refreshed, but allow/exclude flags kept.
        $this->assertTrue(WholesaleCategory::firstWhere('external_id', '1')->is_allowed);
        $this->assertTrue(WholesaleProduct::firstWhere('external_id', '101')->is_excluded);
    }

    // --- admin import -------------------------------------------------------

    public function test_admin_imports_a_product_as_a_live_supply_listing(): void
    {
        WholesaleCategory::create(['provider' => 'classytee', 'external_id' => '1', 'name' => 'Facebook', 'icon_url' => 'https://example.com/fb.png', 'is_allowed' => true]);
        $staged = WholesaleProduct::create(['provider' => 'classytee', 'external_id' => '101', 'category_external_id' => '1', 'name' => 'FB USA', 'cost_ngn' => 2000, 'stock_count' => 150, 'in_stock' => true]);
        $category = MarketplaceCategory::create(['name' => 'Social', 'slug' => 'social', 'is_active' => true]);

        $this->actingAs($this->admin())->post(route('admin.wholesale.products.import', $staged), [
            'category_id' => $category->id, 'price_ngn' => 3500, 'rights_attested' => '1',
        ])->assertRedirect();

        $live = MarketplaceProduct::where('external_id', '101')->firstOrFail();
        $this->assertSame('wholesale', $live->source);
        $this->assertSame(WholesaleSupply::vendorId(), $live->vendor_id);
        $this->assertSame('3500.00', (string) $live->price_ngn);
        // The supplier's category icon becomes the product image, so it isn't blank.
        $this->assertSame('https://example.com/fb.png', $live->imageUrl());
        $this->assertTrue($staged->fresh()->is_imported);
        $this->assertSame($live->id, $staged->fresh()->product_id);
    }

    public function test_cannot_import_from_a_disallowed_category(): void
    {
        WholesaleCategory::create(['provider' => 'classytee', 'external_id' => '1', 'name' => 'Facebook', 'is_allowed' => false]);
        $staged = WholesaleProduct::create(['provider' => 'classytee', 'external_id' => '101', 'category_external_id' => '1', 'name' => 'FB', 'cost_ngn' => 2000]);
        $category = MarketplaceCategory::create(['name' => 'Social', 'slug' => 'social', 'is_active' => true]);

        $this->actingAs($this->admin())->post(route('admin.wholesale.products.import', $staged), [
            'category_id' => $category->id, 'price_ngn' => 3500, 'rights_attested' => '1',
        ])->assertRedirect();

        $this->assertSame(0, MarketplaceProduct::where('source', 'wholesale')->count());
    }

    public function test_non_admin_cannot_import(): void
    {
        WholesaleCategory::create(['provider' => 'classytee', 'external_id' => '1', 'name' => 'Facebook', 'is_allowed' => true]);
        $staged = WholesaleProduct::create(['provider' => 'classytee', 'external_id' => '101', 'category_external_id' => '1', 'name' => 'FB', 'cost_ngn' => 2000]);
        $category = MarketplaceCategory::create(['name' => 'Social', 'slug' => 'social', 'is_active' => true]);

        $this->actingAs(User::factory()->create())->post(route('admin.wholesale.products.import', $staged), [
            'category_id' => $category->id, 'price_ngn' => 3500, 'rights_attested' => '1',
        ])->assertForbidden();
    }

    public function test_admin_can_open_the_wholesale_page_and_allowlist_a_category(): void
    {
        $cat = WholesaleCategory::create(['provider' => 'classytee', 'external_id' => '1', 'name' => 'Facebook', 'is_allowed' => false]);

        $this->actingAs($this->admin())->get(route('admin.wholesale.index'))->assertOk()->assertSee('Wholesale reselling');

        $this->actingAs($this->admin())->put(route('admin.wholesale.categories.toggle', $cat))->assertRedirect();
        $this->assertTrue($cat->fresh()->is_allowed);
    }

    public function test_non_admin_is_redirected_from_the_wholesale_page(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.wholesale.index'))->assertRedirect(route('dashboard'));
    }

    // --- fulfilment ---------------------------------------------------------

    public function test_purchase_delivers_credentials_and_holds_the_order(): void
    {
        Http::fake(['*/purchase' => Http::response([
            'status' => 'success',
            'order_details' => ['order_id' => 'API_ORD_260512_A1B2C3D4'],
            'delivered_items' => [['log_id' => 5501, 'credentials' => 'uid:password:email:cookies']],
        ], 200)]);

        $product = $this->importedProduct(['price_ngn' => 2500]);
        $buyer = User::factory()->create(['balance' => 10.00]);

        $order = app(MarketplaceOrderService::class)->purchase($buyer, $product);

        $this->assertSame(MarketOrderStatus::Held, $order->status);
        $this->assertSame('API_ORD_260512_A1B2C3D4', $order->external_order_id);
        $this->assertNotNull($order->inventory_id);
        $this->assertContains('uid:password:email:cookies', $order->inventory->revealCredentials());
        $this->assertEqualsWithDelta(7.5, (float) $buyer->fresh()->balance, 0.0001); // 10 - (2500/1000)
    }

    public function test_out_of_stock_upstream_refunds_the_buyer(): void
    {
        Http::fake(['*/purchase' => Http::response(['status' => 'error', 'message' => 'Product out of stock'], 200)]);

        $product = $this->importedProduct(['price_ngn' => 2500]);
        $buyer = User::factory()->create(['balance' => 10.00]);

        try {
            app(MarketplaceOrderService::class)->purchase($buyer, $product);
            $this->fail('Expected the purchase to fail.');
        } catch (\App\Exceptions\OutOfStockException) {
            // expected
        }

        $this->assertEqualsWithDelta(10.0, (float) $buyer->fresh()->balance, 0.0001); // fully refunded
        $this->assertTrue(MarketplaceOrder::firstWhere('buyer_id', $buyer->id)->refund_processed);
    }

    public function test_network_failure_mid_purchase_refunds_and_flags_uncertain(): void
    {
        Http::fake(['*/purchase' => fn () => throw new ConnectionException('timeout')]);

        $product = $this->importedProduct(['price_ngn' => 2500]);
        $buyer = User::factory()->create(['balance' => 10.00]);

        try {
            app(MarketplaceOrderService::class)->purchase($buyer, $product);
            $this->fail('Expected the purchase to fail.');
        } catch (\App\Exceptions\OutOfStockException) {
            // expected
        }

        $order = MarketplaceOrder::firstWhere('buyer_id', $buyer->id);
        $this->assertTrue($order->provider_uncertain);
        $this->assertTrue($order->refund_processed);
        $this->assertEqualsWithDelta(10.0, (float) $buyer->fresh()->balance, 0.0001);
    }

    public function test_wholesale_product_shows_in_the_storefront_without_local_inventory(): void
    {
        $product = $this->importedProduct(['name' => 'Facebook USA Aged']);

        $this->actingAs(User::factory()->create())
            ->get(route('marketplace.index'))
            ->assertOk()
            ->assertSee('Facebook USA Aged');
    }
}
