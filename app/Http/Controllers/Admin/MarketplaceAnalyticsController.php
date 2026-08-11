<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminMetrics;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Marketplace analytics dashboard. Slices AdminMetrics (the single source) for
 * sales, site commission, and the top product / category / vendor breakdowns.
 * Marketplace money is native NGN (never USD-converted).
 */
class MarketplaceAnalyticsController extends Controller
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

        $trend = $this->metrics->marketplaceSalesTrendNgn($from, $to);
        $topProducts = $this->metrics->marketplaceTopProductsNgn();
        $byCategory = $this->metrics->marketplaceRevenueByCategoryNgn();
        $topVendors = $this->metrics->marketplaceTopVendorsNgn();

        $chartData = [
            'currency' => '₦',
            'trend' => [
                'labels' => $trend->pluck('date')->all(),
                'sales' => $trend->pluck('sales')->all(),
                'commission' => $trend->pluck('commission')->all(),
            ],
            'byProduct' => [
                'labels' => $topProducts->pluck('name')->all(),
                'data' => $topProducts->pluck('revenue')->all(),
            ],
            'byCategory' => [
                'labels' => $byCategory->pluck('name')->all(),
                'data' => $byCategory->pluck('revenue')->all(),
            ],
        ];

        return view('admin.analytics.marketplace', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'kpiSalesNgn' => $this->metrics->marketplaceSalesNgn(),
            'kpiCommissionNgn' => $this->metrics->marketplaceCommissionTotalNgn(),
            'topProduct' => $topProducts->first(),
            'topCategory' => $byCategory->first(),
            'topProducts' => $topProducts,
            'topVendors' => $topVendors,
            'chartData' => $chartData,
        ]);
    }
}
