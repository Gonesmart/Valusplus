<?php

namespace Tests\Feature;

use App\Exceptions\WholesaleException;
use App\Services\Wholesale\WholesaleManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The ClassyTee adapter parses the documented responses and never leaks the key.
 */
class WholesaleAdapterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function driver()
    {
        return app(WholesaleManager::class)->driver('classytee');
    }

    public function test_parses_balance_categories_and_products(): void
    {
        Http::fake([
            '*/balance*' => Http::response(['status' => 'success', 'data' => ['balance' => 15000.00, 'currency' => 'NGN']], 200),
            '*/categories*' => Http::response(['status' => 'success', 'data' => [
                ['category_id' => 1, 'category_name' => 'Facebook Accounts', 'slug' => 'facebook'],
            ]], 200),
            '*/products*' => Http::response(['status' => 'success', 'products' => [
                ['product_id' => 101, 'name' => 'FB USA', 'price' => 2500.00, 'stock_count' => 150, 'in_stock' => true, 'min_order' => 1, 'max_order' => 10],
            ]], 200),
        ]);

        $driver = $this->driver();

        $this->assertSame(15000.0, $driver->getBalance());
        $this->assertSame('1', $driver->getCategories()->first()['external_id']);
        $product = $driver->getProducts('1')->first();
        $this->assertSame('101', $product['external_id']);
        $this->assertSame(2500.0, $product['cost_ngn']);
        $this->assertTrue($product['in_stock']);
    }

    public function test_purchase_returns_the_delivered_credentials(): void
    {
        Http::fake(['*/purchase' => Http::response([
            'status' => 'success',
            'order_details' => ['order_id' => 'API_ORD_X'],
            'delivered_items' => [['credentials' => 'uid:pw:email:cookies']],
        ], 200)]);

        $result = $this->driver()->purchase('101', 1);

        $this->assertSame('API_ORD_X', $result->externalOrderId);
        $this->assertSame('uid:pw:email:cookies', $result->firstCredential());
    }

    public function test_rejected_key_throws(): void
    {
        Http::fake(['*/balance*' => Http::response(['status' => 'error'], 403)]);

        $this->expectException(WholesaleException::class);
        $this->driver()->getBalance();
    }
}
