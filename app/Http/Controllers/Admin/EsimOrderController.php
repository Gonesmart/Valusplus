<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EsimOrderStatus;
use App\Enums\EsimProvider;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EsimOrder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Read-only admin view of every eSIM order (the SMS Rentals analogue). Shows
 * the real provider name (admin-only), customer, plan, ICCID, status, and the
 * profit/loss figures that feed the P&L report.
 */
class EsimOrderController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', '');

        $orders = EsimOrder::query()
            ->with(['user', 'plan', 'profile'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('user', fn ($u) => $u->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                ->orWhereHas('profile', fn ($p) => $p->where('iccid', 'like', "%{$search}%"))
                ->orWhere('transaction_id', 'like', "%{$search}%")))
            ->when(EsimOrderStatus::tryFrom($status) !== null, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.esim.orders', [
            'orders' => $orders,
            'search' => $search,
            'status' => $status,
            'statuses' => EsimOrderStatus::cases(),
            'adminName' => fn (string $key) => EsimProvider::adminName($key),
            'kpiOrders' => EsimOrder::count(),
            'kpiCompleted' => EsimOrder::where('status', EsimOrderStatus::Completed)->count(),
            'kpiProfit' => (float) EsimOrder::where('profit', '>', 0)->sum('profit'),
        ]);
    }

    /**
     * Full read-only detail of one eSIM order for investigation: the real
     * provider (admin-only), plan, ICCID + activation data, status and money.
     * The activation code is a fulfilment credential, so viewing it is audited.
     */
    public function show(Request $request, EsimOrder $order): View
    {
        $order->load(['user', 'plan', 'profile']);

        if ($order->profile?->activation_code) {
            AuditLog::record($request->user(), 'esim.activation_viewed', "eSIM order #{$order->id}");
        }

        return view('admin.esim.show', [
            'order' => $order,
            'adminName' => fn (string $key) => EsimProvider::adminName($key),
        ]);
    }
}
