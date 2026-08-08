<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Locks the invariant that admin manual balance adjustments (transactions of
 * type `adjustment`) never count toward business revenue/profit. Every P&L
 * figure sums the `orders` table; adjustments only write `transactions`. If a
 * future KPI ever does Transaction::sum('amount') without excluding
 * adjustments, this test is the tripwire.
 */
class AdminReportingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_adjustment_never_affects_revenue_or_profit(): void
    {
        Setting::set('usd_ngn_rate', '1400');
        Setting::set('usd_ngn_buffer_percent', '2'); // effective rate 1428

        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
        $customer = User::factory()->create(['role' => UserRole::User, 'balance' => 0]);

        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => 'wa']);
        $country = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'smspool', 'provider_country_code' => '1']);

        // One completed order — the only thing that should drive revenue/profit.
        $customer->orders()->create([
            'provider' => 'smspool', 'provider_order_id' => 'X1',
            'service_id' => $service->id, 'country_id' => $country->id,
            'phone_number' => '+15550000000',
            'cost' => 0.35, 'user_price' => 0.4375, 'profit' => 0.0875,
            'status' => OrderStatus::Completed, 'code' => '123456',
        ]);

        // A huge manual admin adjustment — must NOT touch any business figure.
        app(WalletService::class)->adjust($customer, 10_000_000, 'test adjustment by admin');

        // --- Invariant: order aggregates are unaffected by the adjustment ---
        $this->assertEquals(0.4375, Order::sum('user_price'));          // Total Revenue source
        $this->assertEquals(0.0875, Order::sum('profit'));              // Profit / gross / net source
        $this->assertEquals(0.0875, Order::where('profit', '>', 0)->sum('profit'));
        $this->assertEquals(0.0, Order::where('profit', '<', 0)->sum('profit')); // cost eaten

        // The adjustment WAS recorded in the ledger (just not in orders).
        $this->assertTrue(
            $customer->transactions()->where('type', TransactionType::Adjustment)->where('amount', 10_000_000)->exists()
        );

        // --- Rendered admin pages reflect only the order, never the adjustment ---
        // Overview: Total Revenue KPI shows the order value (0.4375 * 1428 = ₦624.75),
        // proving revenue is NOT the $10M adjustment (which would be ₦14.28 billion).
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('₦624.75');

        // Reports page is purely order-derived (no transaction list). The adjustment's
        // NGN value (₦14,280,000,000) must appear NOWHERE on it.
        $this->actingAs($admin)->get('/admin/reports')
            ->assertOk()
            ->assertSee('₦124.95')          // gross/net profit from the order (0.0875 * 1428)
            ->assertDontSee('14,280,000,000');
    }
}
