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
        // Every figure comes from AdminMetrics — the single source of truth —
        // so Overview can never diverge from P&L or the KPI bands. Revenue and
        // profit are USD (accounting currency), converted for display via toNgn.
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
