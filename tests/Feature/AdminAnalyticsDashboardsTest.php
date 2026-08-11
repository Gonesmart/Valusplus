<?php

namespace Tests\Feature;

use App\Enums\InventoryStatus;
use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AdminMetrics;
use App\Services\Marketplace\MarketplaceOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The two new admin analytics dashboards (eSIM + Marketplace): the pages render
 * for an admin, and the marketplace metrics report the right top performers +
 * site commission.
 */
class AdminAnalyticsDashboardsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    public function test_esim_analytics_page_renders_for_admin(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.analytics.esim'))
            ->assertOk()
            ->assertSee('eSIM Analytics')
            ->assertSee('Active Subscriptions');
    }

    public function test_marketplace_analytics_page_renders_for_admin(): void
    {
        config(['marketplace.feature_enabled' => true]);

        $this->actingAs($this->admin())
            ->get(route('admin.analytics.marketplace'))
            ->assertOk()
            ->assertSee('Marketplace Analytics')
            ->assertSee('Site Commission');
    }

    public function test_marketplace_metrics_report_top_performers_and_site_commission(): void
    {
        config(['marketplace.feature_enabled' => true]);
        Setting::set('usd_ngn_rate', '1000');

        $vendor = Vendor::create([
            'user_id' => User::factory()->create()->id, 'display_name' => 'Acme',
            'status' => VendorStatus::Active, 'tier' => VendorTier::Tier1, 'approved_at' => now(),
        ]);
        $cat = MarketplaceCategory::firstOrCreate(['slug' => 'vpn'], ['name' => 'VPN', 'is_active' => true]);
        $product = MarketplaceProduct::create([
            'vendor_id' => $vendor->id, 'category_id' => $cat->id, 'name' => 'Premium VPN',
            'slug' => 'premium-vpn', 'description' => 'd', 'price_ngn' => 5000, 'status' => 'active',
        ]);
        $product->inventory()->create(['status' => InventoryStatus::Available, 'username' => 'u', 'password' => 'p', 'rights_attested' => true]);

        $buyer = User::factory()->create(['balance' => 100]);
        app(MarketplaceOrderService::class)->purchase($buyer, $product);

        $metrics = app(AdminMetrics::class);

        // ₦5000 sale, Tier 1 = 15% -> ₦750 site commission (kept after vendor share).
        $this->assertEqualsWithDelta(5000.00, $metrics->marketplaceSalesNgn(), 0.01);
        $this->assertEqualsWithDelta(750.00, $metrics->marketplaceCommissionTotalNgn(), 0.01);

        $this->assertSame('Premium VPN', $metrics->marketplaceTopProductsNgn()->first()['name']);
        $this->assertSame('VPN', $metrics->marketplaceRevenueByCategoryNgn()->first()['name']);

        $topVendor = $metrics->marketplaceTopVendorsNgn()->first();
        $this->assertSame('Acme', $topVendor['name']);
        $this->assertSame('Tier 1', $topVendor['tier']);
        $this->assertEqualsWithDelta(750.00, $topVendor['commission'], 0.01);
    }
}
