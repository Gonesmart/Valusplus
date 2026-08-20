<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Services\AdminMetrics;
use App\Services\ProviderPerformance;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly AdminMetrics $metrics,
        private readonly ProviderPerformance $performance,
    ) {}

    public function index(): View
    {
        // Keep the provider performance snapshot fresh without a cron: the admin
        // dashboard is hit regularly, so refresh it here when it's stale (>48h).
        // Cheap (a Setting read); only recomputes once per window.
        $this->performance->refreshIfStale();

        // Every figure comes from AdminMetrics, the single source of truth, // so Overview can never diverge from P&L or the KPI bands. Revenue and
        // profit are USD (accounting currency), converted for display via toNgn.
        // Overview is the SMS cockpit. eSIM and Marketplace each have their own
        // dedicated Analytics page, so their figures are NOT mixed in here.
        return view('admin.dashboard', [
            'totalUsers' => $this->metrics->customerCount(),
            'totalRevenue' => $this->metrics->totalRevenueUsd(),
            'totalProfit' => $this->metrics->totalProfitUsd(),
            'activeRentals' => $this->metrics->activeRentals(),
            'pendingDeposits' => $this->metrics->pendingDepositCount(),
            'recentTransactions' => $this->metrics->recentTransactions(8),
            'recentOrders' => $this->metrics->recentRentals(8),
            'toNgn' => fn (float $usd) => $this->metrics->toNgn($usd),
            'transactionType' => TransactionType::class,
        ]);
    }
}
