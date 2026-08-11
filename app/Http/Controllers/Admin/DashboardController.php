<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Services\AdminMetrics;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly AdminMetrics $metrics) {}

    public function index(): View
    {
        // Every figure comes from AdminMetrics, the single source of truth, // so Overview can never diverge from P&L or the KPI bands. Revenue and
        // profit are USD (accounting currency), converted for display via toNgn.
        // The Marketplace band only appears once the module is live, so the
        // Overview stays uncluttered while it is dormant. Money here is native
        // NGN (never USD-converted).
        $marketplace = config('marketplace.feature_enabled') ? [
            'sales' => $this->metrics->marketplaceSalesNgn(),
            'commission' => $this->metrics->marketplaceCommissionEarnedNgn(),
            'held' => $this->metrics->marketplaceHeldNgn(),
            'pendingPayoutsNgn' => $this->metrics->marketplacePendingPayoutsNgn(),
            'pendingPayoutCount' => $this->metrics->marketplacePendingPayoutCount(),
            'activeDisputes' => $this->metrics->marketplaceActiveDisputeCount(),
            'orders' => $this->metrics->marketplaceOrderCount(),
            'vendors' => $this->metrics->activeVendorCount(),
            'products' => $this->metrics->activeMarketplaceProductCount(),
        ] : null;

        return view('admin.dashboard', [
            'totalUsers' => $this->metrics->customerCount(),
            'totalRevenue' => $this->metrics->totalRevenueUsd(),
            'totalProfit' => $this->metrics->totalProfitUsd(),
            'activeRentals' => $this->metrics->activeRentals(),
            'pendingDeposits' => $this->metrics->pendingDepositCount(),
            'recentTransactions' => $this->metrics->recentTransactions(8),
            'recentOrders' => $this->metrics->recentRentals(8),
            'marketplace' => $marketplace,
            'toNgn' => fn (float $usd) => $this->metrics->toNgn($usd),
            'transactionType' => TransactionType::class,
        ]);
    }
}
