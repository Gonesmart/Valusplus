<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Order;
use App\Services\AdminMetrics;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin rentals (orders) list. KPI counts come from AdminMetrics::orderStatusCounts()
 *, the exact same source P&L and the Analytics donut read, so the numbers here
 * cannot disagree with those pages.
 */
class RentalController extends Controller
{
    public function __construct(
        private readonly AdminMetrics $metrics,
        private readonly OrderService $orders,
    ) {}

    public function index(Request $request): View
    {
        $orders = Order::query()
            ->with(['user', 'service', 'country'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search');
                $q->where(fn ($s) => $s->where('phone_number', 'like', "%{$term}%")
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$term}%"))
                    ->orWhereHas('service', fn ($sv) => $sv->where('name', 'like', "%{$term}%")));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        $counts = $this->metrics->orderStatusCounts();

        return view('admin.rentals.index', [
            'orders' => $orders,
            'statuses' => collect(OrderStatus::cases())->mapWithKeys(fn ($c) => [$c->value => ucfirst($c->value)])->all(),
            // KPI band, same grouped source as P&L / the donut. "Successful" =
            // the completed bucket. "Refunded" counts every order whose wallet
            // refund actually completed (customer cancel, admin cancel, expiry
            // or provider refund all land here) via refund_processed, NOT just
            // the Refunded status, so a customer cancellation now shows up.
            'kpiTotal' => $this->metrics->totalRentals(),
            'kpiSuccessful' => (int) ($counts[OrderStatus::Completed->value] ?? 0),
            'kpiPending' => (int) ($counts[OrderStatus::Pending->value] ?? 0),
            'kpiRefunded' => $this->metrics->refundedRentalCount(),
            'toNgn' => fn (float $usd) => $this->metrics->toNgn($usd),
        ]);
    }

    /**
     * Full read-only detail of one rental for investigation: the real provider
     * (admin-only), the provider order id, phone number, the received code, and
     * the money/refund fields.
     */
    public function show(Order $order): View
    {
        $order->load(['user', 'service', 'country']);

        return view('admin.rentals.show', [
            'order' => $order,
            'toNgn' => fn (float $usd) => $this->metrics->toNgn($usd),
        ]);
    }

    /**
     * Admin cancel: no 3-minute wait, no hourly limit (an admin isn't
     * subject to the abuse guard the customer self-cancel path enforces).
     * Audit-logged since it's a real action against a user's order/wallet.
     */
    public function cancel(Request $request, Order $order): RedirectResponse
    {
        if ($order->status !== OrderStatus::Pending) {
            return back()->with('error', 'Only pending orders can be cancelled.');
        }

        $this->orders->cancelOrder($order, 'Cancelled by admin.', isAdmin: true);

        AuditLog::record($request->user(), 'order.cancelled', "Order #{$order->id}");

        return back()->with('status', 'Order cancelled and refunded.');
    }
}
