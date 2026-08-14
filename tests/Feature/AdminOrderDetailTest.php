<?php

namespace Tests\Feature;

use App\Enums\EsimOrderStatus;
use App\Enums\InventoryStatus;
use App\Enums\MarketOrderStatus;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Models\AuditLog;
use App\Models\Country;
use App\Models\EsimOrder;
use App\Models\EsimPlan;
use App\Models\EsimProfile;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceInventory;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admins can open a detail page for each of the three order types (SMS, eSIM,
 * marketplace) to investigate: the REAL provider (admin-only), the delivered
 * code/credentials, and the money/refund state.
 */
class AdminOrderDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.feature_enabled' => true]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    public function test_admin_sees_sms_order_detail_with_real_provider_and_code(): void
    {
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => '5']);
        $country = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'smspool', 'provider_country_code' => '1']);
        $order = Order::create([
            'user_id' => User::factory()->create()->id, 'provider' => 'smspool', 'provider_order_id' => 'ord_9',
            'service_id' => $service->id, 'country_id' => $country->id, 'phone_number' => '15551234567',
            'cost' => 1, 'user_price' => 1.5, 'profit' => 0.5, 'status' => OrderStatus::Completed, 'code' => '123456',
        ]);

        $this->actingAs($this->admin())->get(route('admin.rentals.show', $order))
            ->assertOk()
            ->assertSee('SMSPool')          // real provider name (admin only)
            ->assertSee('15551234567')
            ->assertSee('123456');
    }

    public function test_admin_sees_esim_order_detail_with_iccid_and_activation(): void
    {
        $user = User::factory()->create();
        $plan = EsimPlan::create([
            'provider' => 'esim_go', 'provider_plan_code' => 'p1', 'name' => 'USA 1GB',
            'country_code' => 'US', 'country_name' => 'United States', 'data_amount_bytes' => 1_000_000_000,
            'duration_days' => 7, 'provider_cost' => 2, 'customer_price' => 3, 'is_active' => true,
        ]);
        $order = EsimOrder::create([
            'user_id' => $user->id, 'provider' => 'esim_go', 'transaction_id' => 'tx1',
            'esim_plan_id' => $plan->id, 'amount_paid' => 3, 'provider_cost' => 2, 'profit' => 1,
            'status' => EsimOrderStatus::Completed,
        ]);
        EsimProfile::create([
            'esim_order_id' => $order->id, 'user_id' => $user->id, 'provider' => 'esim_go',
            'iccid' => '8944000000000001', 'activation_code' => 'LPA:1$smdp$MATCH',
        ]);

        $this->actingAs($this->admin())->get(route('admin.esim.orders.show', $order))
            ->assertOk()
            ->assertSee('8944000000000001')
            ->assertSee('LPA:1$smdp$MATCH');

        $this->assertDatabaseHas('audit_logs', ['action' => 'esim.activation_viewed']);
    }

    public function test_admin_sees_marketplace_order_credentials_and_audits_the_view(): void
    {
        $vendor = Vendor::create([
            'user_id' => User::factory()->create()->id, 'display_name' => 'Acme',
            'status' => VendorStatus::Active, 'tier' => VendorTier::Tier1, 'approved_at' => now(),
        ]);
        $category = MarketplaceCategory::create(['name' => 'VPN', 'slug' => 'vpn', 'is_active' => true]);
        $product = MarketplaceProduct::create([
            'vendor_id' => $vendor->id, 'category_id' => $category->id, 'name' => 'Premium VPN',
            'slug' => 'premium-vpn', 'description' => 'd', 'price_ngn' => 5000, 'status' => 'active',
        ]);
        $order = MarketplaceOrder::create([
            'buyer_id' => User::factory()->create()->id, 'vendor_id' => $vendor->id, 'product_id' => $product->id,
            'amount_ngn' => 5000, 'amount_usd' => 5, 'status' => MarketOrderStatus::Held,
        ]);
        $item = MarketplaceInventory::create([
            'product_id' => $product->id, 'status' => InventoryStatus::Sold, 'order_id' => $order->id,
            'username' => 'vpnuser', 'password' => 'sup3rs3cret',
        ]);
        $order->update(['inventory_id' => $item->id]);

        $this->actingAs($this->admin())->get(route('admin.marketplace.orders.show', $order))
            ->assertOk()
            ->assertSee('vpnuser')
            ->assertSee('sup3rs3cret');

        $this->assertDatabaseHas('audit_logs', ['action' => 'marketplace.credentials_viewed']);
    }

    public function test_non_admin_cannot_open_admin_order_details(): void
    {
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => '5']);
        $country = Country::create(['name' => 'US', 'iso_code' => 'US', 'provider' => 'smspool', 'provider_country_code' => '1']);
        $order = Order::create([
            'user_id' => User::factory()->create()->id, 'provider' => 'smspool', 'provider_order_id' => 'ord_x',
            'service_id' => $service->id, 'country_id' => $country->id, 'phone_number' => '1', 'cost' => 1,
            'user_price' => 1, 'profit' => 0, 'status' => OrderStatus::Completed,
        ]);

        $this->actingAs(User::factory()->create())->get(route('admin.rentals.show', $order))
            ->assertRedirect(route('dashboard'));
    }
}
