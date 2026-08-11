<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminMetrics;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * eSIM analytics dashboard. Like the SMS Analytics page, it adds NO money logic
 * of its own, only slices AdminMetrics (the single source) by date and shapes
 * the result for Chart.js. eSIM money is USD internally (amount_paid / profit);
 * only NGN reaches the browser.
 */
class EsimAnalyticsController extends Controller
{
    public function __construct(private readonly AdminMetrics $metrics) {}

    public function index(Request $request): View
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $to = $request->filled('to')
            ? Carbon::parse($request->date('to'))->endOfDay()
            : Carbon::now()->endOfDay();
        $from = $request->filled('from')
            ? Carbon::parse($request->date('from'))->startOfDay()
            : (clone $to)->subDays(29)->startOfDay();

        $toNgn = fn (float $usd) => $this->metrics->toNgn($usd);

        $trend = $this->metrics->esimRevenueProfitTrendUsd($from, $to);
        $buckets = $this->metrics->esimStatusBuckets();
        $topPlans = $this->metrics->esimTopPlansByRevenueUsd($from, $to);

        $chartData = [
            'currency' => '₦',
            'trend' => [
                'labels' => $trend->pluck('date')->all(),
                'revenue' => $trend->map(fn ($p) => $toNgn((float) $p['revenue']))->all(),
                'profit' => $trend->map(fn ($p) => $toNgn((float) $p['profit']))->all(),
            ],
            'donut' => [
                'labels' => ['Completed', 'Failed / Refunded', 'Provisioning'],
                'data' => [$buckets['completed'], $buckets['failed'], $buckets['pending']],
            ],
            'topPlans' => [
                'labels' => $topPlans->pluck('name')->all(),
                'data' => $topPlans->map(fn ($p) => $toNgn((float) $p['revenue']))->all(),
            ],
        ];

        return view('admin.analytics.esim', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'kpiVolumeNgn' => $toNgn($this->metrics->esimRevenueUsd()),
            'kpiProfitNgn' => $toNgn($this->metrics->esimProfitUsd()),
            'kpiActiveSubscriptions' => $this->metrics->esimActiveSubscriptions(),
            'kpiTransactions' => $this->metrics->esimTransactionCount(),
            'statusBuckets' => $buckets,
            'chartData' => $chartData,
        ]);
    }
}
