<?php

namespace Tests\Feature;

use App\Enums\DepositStatus;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminMetrics;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Locks the "single source of truth" invariant: every revenue/profit/balance/
 * volume/count figure comes from AdminMetrics, so the KPI bands, Overview, P&L
 * and Analytics can never show two different numbers for the same thing.
 */
class AdminMetricsReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private ?User $buyer = null;

    private function metrics(): AdminMetrics
    {
        return $this->app->make(AdminMetrics::class);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now(), 'balance' => 0]);
    }

    private function seedBusiness(): void
    {
        Setting::set('usd_ngn_rate', '1400');
        Setting::set('usd_ngn_buffer_percent', '2'); // effective 1428

        // Wallet balances (USD). Sum = 8.50 USD.
        User::factory()->create(['role' => UserRole::User, 'balance' => 5.00]);
        $buyer = User::factory()->create(['role' => UserRole::User, 'balance' => 3.50]);
        $this->buyer = $buyer;

        $country = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'smspool', 'provider_country_code' => '1']);
        $wa = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => 'wa']);
        $tg = Service::create(['name' => 'Telegram', 'provider' => 'smspool', 'provider_service_code' => 'tg']);

        $mk = function (Service $s, string $status, float $userPrice, float $cost, float $profit) use ($buyer, $country): void {
            Order::create([
                'user_id' => $buyer->id, 'provider' => 'smspool', 'provider_order_id' => uniqid(),
                'service_id' => $s->id, 'country_id' => $country->id, 'phone_number' => '+15550000000',
                'cost' => $cost, 'user_price' => $userPrice, 'profit' => $profit, 'status' => $status,
                'expires_at' => now()->addMinutes(10),
            ]);
        };

        // Revenue Σuser_price = 3.50; Profit Σ = 0.15; gross = 0.75; eaten = 0.60.
        $mk($wa, OrderStatus::Completed->value, 0.50, 0.35, 0.15);
        $mk($wa, OrderStatus::Completed->value, 1.00, 0.60, 0.40);
        $mk($tg, OrderStatus::Expired->value, 0.50, 0.40, -0.40);   // failed, ate cost
        $mk($tg, OrderStatus::Refunded->value, 0.50, 0.30, 0.00);   // provider refunded, wash
        $mk($tg, OrderStatus::Cancelled->value, 0.50, 0.20, -0.20); // failed, ate cost
        $mk($wa, OrderStatus::Pending->value, 0.50, 0.30, 0.20);    // still live

        // Deposits, amount_ngn / fee_ngn are NATIVE NGN. Volume = 18000, fees = 180.
        $dep = function (string $status, float $ngn, float $fee) use ($buyer): void {
            $buyer->deposits()->create([
                'gateway' => 'transactpay', 'gateway_reference' => 'REF-'.uniqid(),
                'amount_ngn' => $ngn, 'fee_ngn' => $fee, 'net_amount_ngn' => $ngn,
                'rate_applied' => 1428, 'amount_usd' => round($ngn / 1428, 4),
                'method' => 'bank_transfer', 'status' => $status,
            ]);
        };
        $dep(DepositStatus::Completed->value, 10000, 100);
        $dep(DepositStatus::Completed->value, 5000, 50);
        $dep(DepositStatus::Pending->value, 2000, 20);
        $dep(DepositStatus::Failed->value, 1000, 10);
    }

    public function test_revenue_and_profit_have_one_definition(): void
    {
        $this->seedBusiness();
        $m = $this->metrics();

        // Gross customer spend (all orders) is unchanged.
        $this->assertEqualsWithDelta(3.50, $m->totalRevenueUsd(), 0.0001);
        $this->assertEqualsWithDelta(3.50, Order::sum('user_price'), 0.0001);

        // Profit = completed revenue − provider cost, completed rentals only.
        // Completed: (0.50 − 0.35) + (1.00 − 0.60) = 0.55. Refunded/cancelled/
        // expired/pending orders contribute nothing.
        $this->assertEqualsWithDelta(1.50, $m->completedRevenueUsd(), 0.0001);
        $this->assertEqualsWithDelta(0.95, $m->providerCostUsd(), 0.0001);
        $this->assertEqualsWithDelta(0.55, $m->profitUsd(), 0.0001);
        $this->assertEqualsWithDelta(0.55, $m->totalProfitUsd(), 0.0001);
        // profit == completed revenue − provider cost, by construction.
        $this->assertEqualsWithDelta($m->profitUsd(), $m->completedRevenueUsd() - $m->providerCostUsd(), 0.0001);
    }

    public function test_services_total_revenue_matches_overview_exactly_on_screen(): void
    {
        $this->seedBusiness();
        $m = $this->metrics();
        $admin = $this->admin();

        // The exact NGN string both pages must render for "Total Revenue".
        $expected = Money::ngn($m->toNgn($m->totalRevenueUsd()));

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee($expected);
        $this->actingAs($admin)->get('/admin/services')->assertOk()->assertSee($expected);
    }

    public function test_analytics_trend_and_top_services_sum_to_the_all_time_totals(): void
    {
        $this->seedBusiness();
        $m = $this->metrics();

        $from = now()->subYear();
        $to = now()->addDay();

        $trend = $m->revenueProfitTrendUsd($from, $to);
        // Trend revenue = gross user_price (reconciles to totalRevenueUsd); the
        // trend profit column is the completed-only spread (reconciles to
        // totalProfitUsd / profitUsd).
        $this->assertEqualsWithDelta($m->totalRevenueUsd(), $trend->sum('revenue'), 0.0001);
        $this->assertEqualsWithDelta($m->totalProfitUsd(), $trend->sum('profit'), 0.0001);

        // Every order has a service, so top-services revenue sums to the total.
        $top = $m->topServicesByRevenueUsd($from, $to);
        $this->assertEqualsWithDelta($m->totalRevenueUsd(), $top->sum('revenue'), 0.0001);
    }

    public function test_donut_buckets_match_pl_failed_refunded_bucketing(): void
    {
        $this->seedBusiness();
        $buckets = $this->metrics()->rentalStatusBuckets();

        // completed = 2; failed = expired + cancelled + refunded = 3; pending = 1.
        $this->assertSame(2, $buckets['completed']);
        $this->assertSame(3, $buckets['failed']);
        $this->assertSame(1, $buckets['pending']);

        // P&L renders the SAME numbers (it reads the same method).
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/reports')
            ->assertOk()
            ->assertSee('3')  // failed/refunded count
            ->assertSee('2'); // completed count
    }

    public function test_analytics_page_renders_with_chart_data(): void
    {
        $this->seedBusiness();

        $this->actingAs($this->admin())->get('/admin/analytics')
            ->assertOk()
            ->assertSee('chart-trend')
            ->assertSee('chart-donut')
            ->assertSee('chart-top-services')
            ->assertSee('chart-user-growth')
            ->assertSee('chart-top-users')
            ->assertSee('analytics-data');
    }

    public function test_rentals_status_counts_match_pl_buckets(): void
    {
        $this->seedBusiness();
        $m = $this->metrics();
        $counts = $m->orderStatusCounts();
        $buckets = $m->rentalStatusBuckets();

        // "Successful" on the Rentals band == the completed bucket P&L/donut use.
        $this->assertSame($buckets['completed'], (int) ($counts[OrderStatus::Completed->value] ?? 0));

        // Cancelled + Refunded + Expired (the Rentals band's failure components)
        // sum EXACTLY to P&L's / the donut's "failed" bucket.
        $cancelled = (int) ($counts[OrderStatus::Cancelled->value] ?? 0);
        $refunded = (int) ($counts[OrderStatus::Refunded->value] ?? 0);
        $expired = (int) ($counts[OrderStatus::Expired->value] ?? 0);
        $this->assertSame($buckets['failed'], $cancelled + $refunded + $expired);
        $this->assertSame(3, $buckets['failed']); // 1 expired + 1 cancelled + 1 refunded
        $this->assertSame(6, $m->totalRentals());

        $this->actingAs($this->admin())->get('/admin/rentals')
            ->assertOk()
            ->assertSee('Total Rentals')
            ->assertSee('Successful');
    }

    /**
     * The Rentals "Refunded" KPI counts refund_processed, not the Refunded
     * status, so a customer cancel (status Cancelled) and an expiry (status
     * Expired) both count, alongside a provider refund. Profit still counts
     * completed sales only, none of these move it.
     */
    public function test_refunded_count_tracks_every_money_returned_order(): void
    {
        Setting::set('usd_ngn_rate', '1400');
        $buyer = User::factory()->create(['role' => UserRole::User, 'balance' => 0]);
        $country = Country::create(['name' => 'US', 'iso_code' => 'US', 'provider' => 'smspool', 'provider_country_code' => '1']);
        $svc = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => 'wa']);

        $mk = fn (string $status, bool $refunded) => Order::create([
            'user_id' => $buyer->id, 'provider' => 'smspool', 'provider_order_id' => uniqid(),
            'service_id' => $svc->id, 'country_id' => $country->id, 'phone_number' => '+15550000000',
            'cost' => 0.30, 'user_price' => 0.50, 'profit' => $refunded ? 0 : 0.20, 'status' => $status,
            'refund_processed' => $refunded, 'expires_at' => now()->addMinutes(10),
        ]);

        $mk(OrderStatus::Completed->value, false); // kept
        $mk(OrderStatus::Cancelled->value, true);  // customer cancel, refunded
        $mk(OrderStatus::Expired->value, true);    // expiry, refunded
        $mk(OrderStatus::Refunded->value, true);   // provider refund
        $mk(OrderStatus::Pending->value, false);   // live

        $m = $this->metrics();

        // 3 orders were refunded to the wallet, regardless of their status label.
        $this->assertSame(3, $m->refundedRentalCount());
        // Profit counts only the one completed sale: 0.50 − 0.30 = 0.20.
        $this->assertEqualsWithDelta(0.20, $m->profitUsd(), 0.0001);
        $this->assertSame(1, $m->completedRentalCount());
    }

    public function test_top_users_spend_matches_users_page_total_spent(): void
    {
        $this->seedBusiness();
        $m = $this->metrics();
        $buyerId = $this->buyer->id;

        // All orders belong to the buyer, so their spend == total revenue.
        $viaMetric = $m->userTotalSpentUsd($buyerId);
        $this->assertEqualsWithDelta(3.50, $viaMetric, 0.0001);
        $this->assertEqualsWithDelta($m->totalRevenueUsd(), $viaMetric, 0.0001);

        // The Analytics "Top Users" entry uses the SAME aggregate.
        $topEntry = $m->topUsersBySpendUsd()->firstWhere('user_id', $buyerId);
        $this->assertNotNull($topEntry);
        $this->assertEqualsWithDelta($viaMetric, $topEntry['spent'], 0.0001);

        // The Users list column (withSum) resolves to the SAME number.
        $userRow = User::withSum('orders as total_spent_usd', 'user_price')->find($buyerId);
        $this->assertEqualsWithDelta($viaMetric, (float) $userRow->total_spent_usd, 0.0001);

        // On screen: the buyer's Total Spent NGN appears on the Users page.
        $expected = Money::ngn($m->toNgn($viaMetric));
        $this->actingAs($this->admin())->get('/admin/users')->assertOk()->assertSee($expected);
    }

    public function test_user_growth_cumulative_reconciles_to_total_users(): void
    {
        $this->seedBusiness(); // creates exactly 2 users, both "now"
        $m = $this->metrics();

        $growth = $m->userGrowthTrend(now()->subYear(), now()->addDay());
        $this->assertSame($m->totalUsers(), (int) $growth->last()['cumulative']);
        $this->assertSame(2, $m->totalUsers());
    }

    public function test_total_balance_is_usd_origin_converted_once_and_volume_is_native_ngn(): void
    {
        $this->seedBusiness();
        $m = $this->metrics();

        // Balance: USD column, summed then converted exactly ONCE.
        $this->assertEqualsWithDelta(8.50, $m->totalUserBalanceUsd(), 0.0001);
        $this->assertEqualsWithDelta(8.50, User::sum('balance'), 0.0001);
        $balanceNgnAt1428 = $m->toNgn($m->totalUserBalanceUsd());
        $this->assertEqualsWithDelta(8.50 * 1428, $balanceNgnAt1428, 0.01); // 12,138.00

        // Volume: NATIVE NGN column, summed as-is, never run through toNgn.
        $volumeNgn = $m->depositVolumeNgn();
        $this->assertEqualsWithDelta(18000, $volumeNgn, 0.01);
        $this->assertEqualsWithDelta((float) \App\Models\Deposit::sum('amount_ngn'), $volumeNgn, 0.01);

        // --- Prove neither is double-treated by moving the FX rate ---
        // Balance NGN must scale with the rate (USD-origin). Volume must NOT
        // change at all (it's already NGN; converting it would be the bug).
        Setting::set('usd_ngn_rate', '2000'); // effective 2040
        $m2 = $this->metrics();

        $balanceNgnAt2040 = $m2->toNgn($m2->totalUserBalanceUsd());
        $this->assertEqualsWithDelta(8.50 * 2040, $balanceNgnAt2040, 0.01); // 17,340.00, rate moved it
        $this->assertNotEqualsWithDelta($balanceNgnAt1428, $balanceNgnAt2040, 1.0);

        $this->assertEqualsWithDelta(18000, $m2->depositVolumeNgn(), 0.01); // unchanged, native NGN
    }

    /**
     * The whole point of giving expired/refunded their own DepositStatus
     * values: if creditCrypto() ever regressed to leaving them Pending, this
     * KPI would silently over-count dead deposits as still-awaiting-payment.
     * This fails the moment that regresses.
     */
    public function test_pending_kpi_excludes_expired_and_refunded_crypto_deposits(): void
    {
        $user = User::factory()->create(['role' => UserRole::User, 'balance' => 0]);

        $cryptoDeposit = fn (string $status) => $user->deposits()->create([
            'gateway' => 'nowpayments', 'gateway_reference' => 'REF-'.uniqid(),
            'amount_ngn' => null, 'fee_ngn' => 0, 'net_amount_ngn' => null, 'rate_applied' => null,
            'amount_usd' => 10, 'method' => 'crypto', 'status' => $status,
        ]);

        $cryptoDeposit(DepositStatus::Pending->value);
        $cryptoDeposit(DepositStatus::Expired->value);
        $cryptoDeposit(DepositStatus::Refunded->value);

        $this->assertSame(1, $this->metrics()->depositCountByStatus(DepositStatus::Pending));
    }
}
