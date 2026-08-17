<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminMetrics;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Analytics / charts dashboard. Adds NO money logic of its own, it only slices
 * AdminMetrics (the single source) by date and shapes the results for Chart.js.
 * Every number here reconciles with Overview / P&L because it comes from the
 * same methods. NGN is computed server-side; only NGN reaches the browser.
 */
class AnalyticsController extends Controller
{
    public function __construct(private readonly AdminMetrics $metrics) {}

    public function index(Request $request): View
    {
        $request->validate([
            'range' => ['nullable', 'in:today,7d,30d'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        // Quick range toggle (Today / 7 days / 30 days). An explicit from/to
        // still overrides it (advanced use). Default: last 30 days.
        $range = $request->input('range', '30d');

        if ($request->filled('from') || $request->filled('to')) {
            $range = 'custom';
            $to = $request->filled('to') ? Carbon::parse($request->date('to'))->endOfDay() : Carbon::now()->endOfDay();
            $from = $request->filled('from') ? Carbon::parse($request->date('from'))->startOfDay() : (clone $to)->subDays(29)->startOfDay();
        } else {
            $to = Carbon::now()->endOfDay();
            $from = match ($range) {
                'today' => Carbon::now()->startOfDay(),
                '7d' => Carbon::now()->subDays(6)->startOfDay(),
                default => Carbon::now()->subDays(29)->startOfDay(),
            };
        }

        $toNgn = fn (float $usd) => $this->metrics->toNgn($usd);

        // Revenue & profit trend (USD → NGN per point). Σ over the whole window
        // equals the range totals below, same user_price / profit columns.
        $trend = $this->metrics->revenueProfitTrendUsd($from, $to);

        // Rental status donut, ALL-TIME, using the exact bucketing P&L uses,
        // so the donut's "failed" slice equals P&L's failed/refunded count.
        $buckets = $this->metrics->rentalStatusBuckets();

        $topServices = $this->metrics->topServicesByRevenueUsd($from, $to);

        // Top users by spend + user growth are ALL-TIME (spend reconciles to the
        // Users page "Total Spent"; growth's cumulative ends at totalUsers()).
        $topUsers = $this->metrics->topUsersBySpendUsd();
        $growth = $this->metrics->userGrowthTrend($from, $to);

        $chartData = [
            'currency' => '₦',
            'trend' => [
                'labels' => $trend->pluck('date')->all(),
                'revenue' => $trend->map(fn ($p) => $toNgn((float) $p['revenue']))->all(),
                'profit' => $trend->map(fn ($p) => $toNgn((float) $p['profit']))->all(),
            ],
            'donut' => [
                'labels' => ['Completed', 'Failed / Refunded', 'Pending'],
                'data' => [$buckets['completed'], $buckets['failed'], $buckets['pending']],
            ],
            'topServices' => [
                'labels' => $topServices->pluck('name')->all(),
                'data' => $topServices->map(fn ($s) => $toNgn((float) $s['revenue']))->all(),
            ],
            'topUsers' => [
                'labels' => $topUsers->pluck('label')->all(),
                'data' => $topUsers->map(fn ($u) => $toNgn((float) $u['spent']))->all(),
            ],
            'userGrowth' => [
                'labels' => $growth->pluck('date')->all(),
                'cumulative' => $growth->pluck('cumulative')->all(),
                'new' => $growth->pluck('new')->all(),
            ],
        ];

        return view('admin.analytics.index', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'range' => $range,
            'kpiTotalUsers' => $this->metrics->totalUsers(),
            // Windowed headline KPIs: the actual money in (completed deposits,
            // native NGN), profit kept, new customers and completed rentals for
            // the selected range. These are what the daily/7-day view reports.
            'kpiDepositsNgn' => $this->metrics->completedDepositVolumeNgn($from, $to),
            'kpiProfitNgn' => $toNgn($this->metrics->profitUsd($from, $to)),
            'kpiNewUsers' => $this->metrics->newUserCount($from, $to),
            'kpiCompletedRentals' => $this->metrics->completedRentalCount($from, $to),
            'statusBuckets' => $buckets,
            'chartData' => $chartData,
            // Recent activity, the SAME source Overview uses, so identical
            // events read identically on both pages.
            'recentTransactions' => $this->metrics->recentTransactions(8),
            'recentRentals' => $this->metrics->recentRentals(8),
            'toNgn' => $toNgn,
        ]);
    }
}
