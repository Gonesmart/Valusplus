<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\Provider;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\AdminMetrics;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(private readonly AdminMetrics $metrics) {}

    public function index(): View
    {
        // All headline figures come from AdminMetrics (the single source), so
        // P&L can never diverge from Overview. USD is the accounting currency;
        // NGN equivalents use the admin-set rate via the shared toNgn().
        //
        // profit is stored per order: completed = user_price - cost (positive);
        // a failed order where we ate the cost = -cost (negative); a
        // provider-refunded failure = 0.
        $grossProfit = $this->metrics->grossProfitUsd();
        $costEaten = $this->metrics->costEatenUsd();
        $netProfit = $this->metrics->netProfitUsd();

        // Bucketed status counts — the SAME method the Analytics donut reads,
        // so the two "failed/refunded" numbers are guaranteed to agree.
        $buckets = $this->metrics->rentalStatusBuckets();

        // Per-provider breakdown — admin sees the REAL supplier names here.
        $byProvider = Order::query()
            ->selectRaw("provider,
                sum(case when profit > 0 then profit else 0 end) as gross,
                sum(case when profit < 0 then -profit else 0 end) as eaten,
                sum(profit) as net,
                count(*) as orders")
            ->groupBy('provider')
            ->get()
            ->map(fn ($r) => [
                // Raw key too — the view links each row to its drill-down
                // (route('admin.reports.show', $key)), which needs the
                // stored provider value, not its admin-facing label.
                'key' => $r->provider,
                'provider' => Provider::adminName($r->provider),
                'gross' => (float) $r->gross,
                'eaten' => (float) $r->eaten,
                'net' => (float) $r->net,
                'orders' => (int) $r->orders,
            ]);

        return view('admin.reports.index', [
            'grossProfit' => $grossProfit,
            'costEaten' => $costEaten,
            'netProfit' => $netProfit,
            'completedCount' => $buckets['completed'],
            'failedCount' => $buckets['failed'],
            'pendingCount' => $buckets['pending'],
            'byProvider' => $byProvider,
            'toNgn' => fn (float $usd) => $this->metrics->toNgn($usd),
        ]);
    }

    /**
     * Per-provider order drill-down — "which orders ate cost, and did the
     * provider actually keep the money?" Real supplier names are fine here:
     * this whole page is already admin-only and already shows them.
     */
    public function show(Request $request, string $provider): View
    {
        $providerEnum = Provider::tryFrom($provider);
        abort_unless($providerEnum, 404);

        $orders = Order::query()
            ->where('provider', $provider)
            ->with(['service', 'country'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search');
                $q->where(fn ($sub) => $sub->where('phone_number', 'like', "%{$term}%")
                    ->orWhereHas('service', fn ($s) => $s->where('name', 'like', "%{$term}%")));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.reports.provider', [
            'providerKey' => $provider,
            'providerLabel' => $providerEnum->adminLabel(),
            'orders' => $orders,
            'statuses' => collect(OrderStatus::cases())->mapWithKeys(fn ($c) => [$c->value => ucfirst($c->value)])->all(),
            'toNgn' => fn (float $usd) => $this->metrics->toNgn($usd),
        ]);
    }
}
