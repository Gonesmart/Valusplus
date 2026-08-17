<?php

namespace App\Services;

use App\Enums\DepositStatus;
use App\Enums\OrderStatus;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use App\Models\Deposit;
use App\Models\Order;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * THE single source of truth for every admin business figure.
 *
 * Revenue, profit, cost-eaten, counts and balances are defined here ONCE and
 * nowhere else, Overview, Profit & Loss, every per-page KPI band, and the
 * Analytics charts all call these methods. This is deliberate: hand-rolling
 * `Order::sum('user_price')` in six views is exactly how a business ends up
 * with two different "revenues". If you need a new figure, add a method here.
 *
 * Currency discipline (locked decision #5):
 *  - *Usd() methods return USD (the accounting currency: users.balance,
 *    orders.cost/user_price/profit are all stored in USD). Convert for display
 *    with toNgn().
 *  - *Ngn() methods return figures whose UNDERLYING COLUMN is already NGN
 *    (deposits.amount_ngn / fee_ngn, money comes in as NGN). These are NEVER
 *    passed through toNgn(); doing so would double-convert.
 */
class AdminMetrics
{
    public function __construct(private readonly PricingCalculator $pricing) {}

    /**
     * Apply an optional [from, to] created_at window to a query. Both null =
     * all time. The ONE place windowing is expressed, so every windowed metric
     * slices the same way.
     *
     * @template TQuery of \Illuminate\Database\Eloquent\Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    private function window($query, ?CarbonInterface $from, ?CarbonInterface $to)
    {
        if ($from !== null && $to !== null) {
            $query->whereBetween('created_at', [$from, $to]);
        }

        return $query;
    }

    // ---------------------------------------------------------------------
    // Orders, revenue & profit (USD)
    // ---------------------------------------------------------------------

    /** Total revenue = what customers paid us across all orders (gross spend). */
    public function totalRevenueUsd(): float
    {
        return (float) Order::sum('user_price');
    }

    /**
     * Money actually sold = user_price on COMPLETED rentals only, over an
     * optional [from, to] window. Refunded/cancelled/expired rentals are
     * excluded: the customer got their money back, so it was never real
     * revenue. This is the "we sold 100k" side of profit.
     */
    public function completedRevenueUsd(?CarbonInterface $from = null, ?CarbonInterface $to = null): float
    {
        return (float) $this->window(
            Order::where('status', OrderStatus::Completed->value), $from, $to,
        )->sum('user_price');
    }

    /**
     * Provider cost we actually paid on COMPLETED rentals only, over an
     * optional window. This is the "costing 67k" side of profit. Refunded
     * rentals are excluded, we no longer guess whether the provider gave the
     * cost back on failures; profit is only ever realised on completed sales.
     */
    public function providerCostUsd(?CarbonInterface $from = null, ?CarbonInterface $to = null): float
    {
        return (float) $this->window(
            Order::where('status', OrderStatus::Completed->value), $from, $to,
        )->sum('cost');
    }

    /**
     * Profit = completed revenue − provider cost, over an optional window. THE
     * single definition of profit: sold minus what those sales cost us, on
     * completed rentals only. No failed/refunded accounting, the business only
     * counts money it actually kept.
     */
    public function profitUsd(?CarbonInterface $from = null, ?CarbonInterface $to = null): float
    {
        return $this->completedRevenueUsd($from, $to) - $this->providerCostUsd($from, $to);
    }

    /** All-time profit, the headline figure. Alias of profitUsd() over all time. */
    public function totalProfitUsd(): float
    {
        return $this->profitUsd();
    }

    public function activeRentals(): int
    {
        return Order::where('status', OrderStatus::Pending->value)->count();
    }

    /**
     * Raw per-status order counts, keyed by the status string.
     *
     * @return Collection<string, int>
     */
    public function orderStatusCounts(): Collection
    {
        return Order::query()
            ->selectRaw('status, count(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');
    }

    /**
     * Rental status bucketed into completed / failed / pending, the SINGLE
     * definition of these buckets. "failed" = expired + cancelled + refunded.
     * Both the P&L failed/refunded count and the Analytics donut read this, so
     * the two failure numbers can never disagree.
     *
     * @return array{completed: int, failed: int, pending: int}
     */
    public function rentalStatusBuckets(): array
    {
        $c = $this->orderStatusCounts();

        return [
            'completed' => (int) ($c[OrderStatus::Completed->value] ?? 0),
            'failed' => (int) (($c[OrderStatus::Expired->value] ?? 0)
                + ($c[OrderStatus::Cancelled->value] ?? 0)
                + ($c[OrderStatus::Refunded->value] ?? 0)),
            'pending' => (int) ($c[OrderStatus::Pending->value] ?? 0),
        ];
    }

    public function totalRentals(): int
    {
        return Order::count();
    }

    /** Completed (successful) rentals over an optional window. */
    public function completedRentalCount(?CarbonInterface $from = null, ?CarbonInterface $to = null): int
    {
        return $this->window(
            Order::where('status', OrderStatus::Completed->value), $from, $to,
        )->count();
    }

    /**
     * Rentals whose wallet refund actually completed, over an optional window.
     * Keyed on refund_processed, not the status label, so it counts EVERY
     * money-returned order, a customer cancel, an admin cancel, an expiry, and
     * a provider refund all refund the wallet and all count here. This is why
     * the Rentals "Refunded" figure now moves when a user cancels.
     */
    public function refundedRentalCount(?CarbonInterface $from = null, ?CarbonInterface $to = null): int
    {
        return $this->window(
            Order::where('refund_processed', true), $from, $to,
        )->count();
    }

    /** One status's count, read from the same grouped source as everything else. */
    public function orderStatusCount(OrderStatus $status): int
    {
        return (int) ($this->orderStatusCounts()[$status->value] ?? 0);
    }

    /** The 8 most recent rentals, the SAME source Overview's panel uses. */
    public function recentRentals(int $limit = 8): Collection
    {
        return Order::with(['user', 'service', 'country'])->latest()->limit($limit)->get();
    }

    // ---------------------------------------------------------------------
    // Users
    // ---------------------------------------------------------------------

    /** All users (matches the Users list's universe). */
    public function totalUsers(): int
    {
        return User::count();
    }

    /** Customers only (role=user), what Overview's "Total Users" card counts. */
    public function customerCount(): int
    {
        return User::where('role', UserRole::User->value)->count();
    }

    /** New customers (role=user) registered in an optional window. */
    public function newUserCount(?CarbonInterface $from = null, ?CarbonInterface $to = null): int
    {
        return $this->window(
            User::where('role', UserRole::User->value), $from, $to,
        )->count();
    }

    public function activeUsers(): int
    {
        return User::where('status', 'active')->count();
    }

    public function adminCount(): int
    {
        return User::where('role', UserRole::Admin->value)->count();
    }

    /** Sum of every wallet balance, in USD (balance is a USD column). */
    public function totalUserBalanceUsd(): float
    {
        return (float) User::sum('balance');
    }

    /**
     * A user's total spend (USD) = sum of user_price across their orders. This
     * is THE single definition of "total spent", the Users list column, the
     * user detail page, and the Analytics "Top Users" chart all resolve to this
     * same aggregate, so a given user's spend is identical everywhere.
     */
    public function userTotalSpentUsd(int $userId): float
    {
        return (float) Order::where('user_id', $userId)->sum('user_price');
    }

    /**
     * Top users by total spend (USD), all-time. Same aggregate as
     * userTotalSpentUsd() / the Users list's withSum, so Σ of every user's
     * spend equals totalRevenueUsd().
     *
     * @return Collection<int, array{user_id: int, label: string, spent: float}>
     */
    public function topUsersBySpendUsd(int $limit = 8): Collection
    {
        return Order::query()
            ->selectRaw('user_id, sum(user_price) as spent')
            ->groupBy('user_id')
            ->orderByDesc('spent')
            ->limit($limit)
            ->with('user:id,name,email')
            ->get()
            ->map(fn ($r): array => [
                'user_id' => (int) $r->user_id,
                'label' => $r->user?->email ?? ('User #'.$r->user_id),
                'spent' => (float) $r->spent,
            ]);
    }

    // ---------------------------------------------------------------------
    // Deposits, amount_ngn / fee_ngn are NATIVE NGN (never converted)
    // ---------------------------------------------------------------------

    public function depositCount(?CarbonInterface $from = null, ?CarbonInterface $to = null): int
    {
        return $this->window(Deposit::query(), $from, $to)->count();
    }

    public function depositCountByStatus(DepositStatus $status, ?CarbonInterface $from = null, ?CarbonInterface $to = null): int
    {
        return $this->window(Deposit::where('status', $status->value), $from, $to)->count();
    }

    /** Sum of amount_ngn for a status, already NGN, do NOT toNgn() this. */
    public function depositSumNgnByStatus(DepositStatus $status, ?CarbonInterface $from = null, ?CarbonInterface $to = null): float
    {
        return (float) $this->window(Deposit::where('status', $status->value), $from, $to)->sum('amount_ngn');
    }

    /** Total deposit volume in NGN (native column), never USD-converted. */
    public function depositVolumeNgn(?CarbonInterface $from = null, ?CarbonInterface $to = null): float
    {
        return (float) $this->window(Deposit::query(), $from, $to)->sum('amount_ngn');
    }

    /**
     * Money that actually landed = amount_ngn on COMPLETED deposits only, over
     * an optional window. Native NGN, never toNgn'd. This is "the actual money
     * being deposited in the website", pending/failed deposits are excluded
     * because nothing was credited.
     */
    public function completedDepositVolumeNgn(?CarbonInterface $from = null, ?CarbonInterface $to = null): float
    {
        return (float) $this->window(
            Deposit::where('status', DepositStatus::Completed->value), $from, $to,
        )->sum('amount_ngn');
    }

    /** Count of completed deposits over an optional window. */
    public function completedDepositCount(?CarbonInterface $from = null, ?CarbonInterface $to = null): int
    {
        return $this->window(
            Deposit::where('status', DepositStatus::Completed->value), $from, $to,
        )->count();
    }

    public function depositFeesNgn(): float
    {
        return (float) Deposit::sum('fee_ngn');
    }

    public function pendingDepositCount(): int
    {
        return $this->depositCountByStatus(DepositStatus::Pending);
    }

    // ---------------------------------------------------------------------
    // Transactions
    // ---------------------------------------------------------------------

    public function transactionCount(): int
    {
        return Transaction::count();
    }

    public function transactionCountByType(TransactionType $type): int
    {
        return Transaction::where('type', $type->value)->count();
    }

    // ---------------------------------------------------------------------
    // Services
    // ---------------------------------------------------------------------

    public function serviceCount(): int
    {
        return Service::count();
    }

    public function activeServiceCount(): int
    {
        return Service::where('is_active', true)->count();
    }

    // ---------------------------------------------------------------------
    // Analytics, same columns, windowed by date. Σ over all time == the
    // all-time totals above (asserted in AdminMetricsReconciliationTest).
    // ---------------------------------------------------------------------

    /**
     * Per-day revenue & profit (USD) over [from, to] inclusive.
     *
     * @return Collection<int, array{date: string, revenue: float, profit: float}>
     */
    public function revenueProfitTrendUsd(CarbonInterface $from, CarbonInterface $to): Collection
    {
        // Profit is the completed-only spread (user_price − cost on completed
        // rentals), matching profitUsd(). Revenue stays gross user_price so it
        // still reconciles to totalRevenueUsd()/top services.
        return Order::query()
            ->selectRaw("date(created_at) as d,
                sum(user_price) as revenue,
                sum(case when status = 'completed' then user_price - cost else 0 end) as profit")
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('d')
            ->orderBy('d')
            ->get()
            ->map(fn ($r): array => [
                'date' => (string) $r->d,
                'revenue' => (float) $r->revenue,
                'profit' => (float) $r->profit,
            ]);
    }

    /**
     * Top services by revenue (USD) over [from, to]. Revenue metric = user_price,
     * the same canonical column as totalRevenueUsd().
     *
     * @return Collection<int, array{name: string, revenue: float}>
     */
    public function topServicesByRevenueUsd(CarbonInterface $from, CarbonInterface $to, int $limit = 8): Collection
    {
        return Order::query()
            ->selectRaw('service_id, sum(user_price) as revenue')
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('service_id')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->with('service:id,name')
            ->get()
            ->map(fn ($r): array => [
                'name' => $r->service?->name ?? 'Unknown',
                'revenue' => (float) $r->revenue,
            ]);
    }

    /**
     * New users per day plus a running cumulative total over [from, to]. The
     * cumulative seeds from users created before `from`, so the last point over
     * an all-time range equals totalUsers().
     *
     * @return Collection<int, array{date: string, new: int, cumulative: int}>
     */
    public function userGrowthTrend(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $running = User::where('created_at', '<', $from)->count();

        return User::query()
            ->selectRaw('date(created_at) as d, count(*) as c')
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('d')
            ->orderBy('d')
            ->get()
            ->map(function ($r) use (&$running): array {
                $running += (int) $r->c;

                return ['date' => (string) $r->d, 'new' => (int) $r->c, 'cumulative' => $running];
            });
    }

    /** The 8 most recent ledger rows, the SAME source Overview's panel uses. */
    public function recentTransactions(int $limit = 8): Collection
    {
        return Transaction::with('user')->latest()->limit($limit)->get();
    }

    // ---------------------------------------------------------------------
    // Marketplace, all money is NATIVE NGN (amount_ngn / commission_ngn /
    // vendor_net_ngn), never USD-converted, same rule as deposits.
    // ---------------------------------------------------------------------

    /** Gross merchandise value: value of delivered (non-reversed) sales, NGN. */
    public function marketplaceSalesNgn(): float
    {
        return (float) \App\Models\MarketplaceOrder::query()
            ->whereNotIn('status', [\App\Enums\MarketOrderStatus::Refunded->value, \App\Enums\MarketOrderStatus::Cancelled->value])
            ->sum('amount_ngn');
    }

    /** Commission we have actually earned: sum over released orders, NGN. */
    public function marketplaceCommissionEarnedNgn(): float
    {
        return (float) \App\Models\MarketplaceOrder::query()
            ->where('status', \App\Enums\MarketOrderStatus::Released->value)
            ->sum('commission_ngn');
    }

    /** Vendor earnings still frozen in the buyer-protection hold (or a dispute), NGN. */
    public function marketplaceHeldNgn(): float
    {
        return (float) \App\Models\MarketplaceOrder::query()
            ->whereIn('status', [\App\Enums\MarketOrderStatus::Held->value, \App\Enums\MarketOrderStatus::Disputed->value])
            ->sum('vendor_net_ngn');
    }

    /** Payouts requested but not yet settled, NGN. */
    public function marketplacePendingPayoutsNgn(): float
    {
        return (float) \App\Models\VendorPayout::query()
            ->where('status', \App\Enums\PayoutStatus::Requested->value)
            ->sum('amount_ngn');
    }

    public function marketplaceOrderCount(): int
    {
        return \App\Models\MarketplaceOrder::count();
    }

    public function marketplaceActiveDisputeCount(): int
    {
        return \App\Models\MarketplaceDispute::query()
            ->whereIn('status', [\App\Enums\DisputeStatus::Open->value, \App\Enums\DisputeStatus::UnderReview->value])
            ->count();
    }

    public function marketplacePendingPayoutCount(): int
    {
        return \App\Models\VendorPayout::where('status', \App\Enums\PayoutStatus::Requested->value)->count();
    }

    public function activeVendorCount(): int
    {
        return \App\Models\Vendor::where('status', \App\Enums\VendorStatus::Active->value)->count();
    }

    public function activeMarketplaceProductCount(): int
    {
        return \App\Models\MarketplaceProduct::where('status', \App\Enums\ProductStatus::Active->value)->count();
    }

    // ---------------------------------------------------------------------
    // eSIM analytics, money is USD internally (amount_paid / profit), same as
    // SMS orders, converted for display with toNgn().
    // ---------------------------------------------------------------------

    /** Total eSIM transaction volume = what customers paid us, USD. */
    public function esimRevenueUsd(): float
    {
        return (float) \App\Models\EsimOrder::sum('amount_paid');
    }

    /** Total eSIM profit = stored spread, net of costs eaten on failed orders, USD. */
    public function esimProfitUsd(): float
    {
        return (float) \App\Models\EsimOrder::sum('profit');
    }

    public function esimTransactionCount(): int
    {
        return \App\Models\EsimOrder::count();
    }

    /** Active subscriptions = eSIM orders whose profile is provisioned & ready. */
    public function esimActiveSubscriptions(): int
    {
        return \App\Models\EsimOrder::where('status', \App\Enums\EsimOrderStatus::Completed->value)->count();
    }

    /**
     * eSIM order status bucketed completed / failed / pending, same shape as the
     * rental buckets. "failed" = failed + refunded + cancelled; "pending" =
     * pending + provisioning (not yet terminal).
     *
     * @return array{completed: int, failed: int, pending: int}
     */
    public function esimStatusBuckets(): array
    {
        $c = \App\Models\EsimOrder::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return [
            'completed' => (int) ($c[\App\Enums\EsimOrderStatus::Completed->value] ?? 0),
            'failed' => (int) (($c[\App\Enums\EsimOrderStatus::Failed->value] ?? 0)
                + ($c[\App\Enums\EsimOrderStatus::Refunded->value] ?? 0)
                + ($c[\App\Enums\EsimOrderStatus::Cancelled->value] ?? 0)),
            'pending' => (int) (($c[\App\Enums\EsimOrderStatus::Pending->value] ?? 0)
                + ($c[\App\Enums\EsimOrderStatus::Provisioning->value] ?? 0)),
        ];
    }

    /**
     * Per-day eSIM revenue & profit (USD) over [from, to] inclusive.
     *
     * @return Collection<int, array{date: string, revenue: float, profit: float}>
     */
    public function esimRevenueProfitTrendUsd(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return \App\Models\EsimOrder::query()
            ->selectRaw('date(created_at) as d, sum(amount_paid) as revenue, sum(profit) as profit')
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('d')->orderBy('d')->get()
            ->map(fn ($r): array => ['date' => (string) $r->d, 'revenue' => (float) $r->revenue, 'profit' => (float) $r->profit]);
    }

    /**
     * Top eSIM plans by revenue (USD) over [from, to].
     *
     * @return Collection<int, array{name: string, revenue: float}>
     */
    public function esimTopPlansByRevenueUsd(CarbonInterface $from, CarbonInterface $to, int $limit = 8): Collection
    {
        return \App\Models\EsimOrder::query()
            ->selectRaw('esim_plan_id, sum(amount_paid) as revenue')
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('esim_plan_id')->orderByDesc('revenue')->limit($limit)
            ->with('plan:id,name')->get()
            ->map(fn ($r): array => ['name' => $r->plan?->name ?? 'Unknown', 'revenue' => (float) $r->revenue]);
    }

    // ---------------------------------------------------------------------
    // Marketplace analytics, money is native NGN (never toNgn'd). Sales +
    // commission exclude reversed orders (refunded / cancelled).
    // ---------------------------------------------------------------------

    private const MARKETPLACE_LIVE_STATUSES_EXCLUDED = ['refunded', 'cancelled'];

    /**
     * Total commission the SITE keeps (its profit after the vendor's share is
     * removed), across all delivered (non-reversed) orders, NGN.
     */
    public function marketplaceCommissionTotalNgn(): float
    {
        return (float) \App\Models\MarketplaceOrder::query()
            ->whereNotIn('status', self::MARKETPLACE_LIVE_STATUSES_EXCLUDED)
            ->sum('commission_ngn');
    }

    /**
     * Top products by gross revenue (NGN).
     *
     * @return Collection<int, array{name: string, category: string, revenue: float, orders: int}>
     */
    public function marketplaceTopProductsNgn(int $limit = 8): Collection
    {
        return \App\Models\MarketplaceOrder::query()
            ->whereNotIn('status', self::MARKETPLACE_LIVE_STATUSES_EXCLUDED)
            ->selectRaw('product_id, sum(amount_ngn) as revenue, count(*) as orders')
            ->groupBy('product_id')->orderByDesc('revenue')->limit($limit)
            ->with('product.category')->get()
            ->map(fn ($r): array => [
                'name' => $r->product?->name ?? 'Unknown',
                'category' => $r->product?->category?->name ?? '-',
                'revenue' => (float) $r->revenue,
                'orders' => (int) $r->orders,
            ]);
    }

    /**
     * Gross revenue by category (NGN), highest first.
     *
     * @return Collection<int, array{name: string, revenue: float}>
     */
    public function marketplaceRevenueByCategoryNgn(int $limit = 10): Collection
    {
        return \App\Models\MarketplaceOrder::query()
            ->whereNotIn('marketplace_orders.status', self::MARKETPLACE_LIVE_STATUSES_EXCLUDED)
            ->join('marketplace_products', 'marketplace_orders.product_id', '=', 'marketplace_products.id')
            ->join('marketplace_categories', 'marketplace_products.category_id', '=', 'marketplace_categories.id')
            ->selectRaw('marketplace_categories.name as name, sum(marketplace_orders.amount_ngn) as revenue')
            ->groupBy('marketplace_categories.name')->orderByDesc('revenue')->limit($limit)->get()
            ->map(fn ($r): array => ['name' => (string) $r->name, 'revenue' => (float) $r->revenue]);
    }

    /**
     * Top vendors by gross revenue (NGN), with tier + the site commission they
     * generated.
     *
     * @return Collection<int, array{name: string, tier: string, revenue: float, commission: float}>
     */
    public function marketplaceTopVendorsNgn(int $limit = 8): Collection
    {
        return \App\Models\MarketplaceOrder::query()
            ->whereNotIn('status', self::MARKETPLACE_LIVE_STATUSES_EXCLUDED)
            ->selectRaw('vendor_id, sum(amount_ngn) as revenue, sum(commission_ngn) as commission')
            ->groupBy('vendor_id')->orderByDesc('revenue')->limit($limit)
            ->with('vendor')->get()
            ->map(fn ($r): array => [
                'name' => $r->vendor?->display_name ?? 'Unknown',
                'tier' => $r->vendor?->tier?->label() ?? '-',
                'revenue' => (float) $r->revenue,
                'commission' => (float) $r->commission,
            ]);
    }

    /**
     * Per-day marketplace sales + site commission (NGN) over [from, to].
     *
     * @return Collection<int, array{date: string, sales: float, commission: float}>
     */
    public function marketplaceSalesTrendNgn(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return \App\Models\MarketplaceOrder::query()
            ->whereNotIn('status', self::MARKETPLACE_LIVE_STATUSES_EXCLUDED)
            ->selectRaw('date(created_at) as d, sum(amount_ngn) as sales, sum(commission_ngn) as commission')
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('d')->orderBy('d')->get()
            ->map(fn ($r): array => ['date' => (string) $r->d, 'sales' => (float) $r->sales, 'commission' => (float) $r->commission]);
    }

    // ---------------------------------------------------------------------
    // Display helper, the ONE USD→NGN conversion path
    // ---------------------------------------------------------------------

    public function toNgn(float $usd): float
    {
        return $this->pricing->convertUsdToNgn($usd);
    }
}
