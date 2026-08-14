<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MarketOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MarketplaceOrder;
use App\Services\Wholesale\WholesaleManager;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Read-only admin view of every marketplace purchase, for investigating an
 * issue. Shows the buyer, the seller (a real vendor, or the wholesaler's real
 * name for imported products, admin-only), and the delivered credentials. The
 * detail page audit-logs any credential view.
 */
class MarketplaceOrderController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $status = (string) $request->input('status', '');

        $orders = MarketplaceOrder::query()
            ->with(['buyer', 'vendor', 'product'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('buyer', fn ($u) => $u->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%"))
                ->orWhere('external_order_id', 'like', "%{$search}%")))
            ->when(MarketOrderStatus::tryFrom($status) !== null, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.marketplace.orders.index', [
            'orders' => $orders,
            'search' => $search,
            'status' => $status,
            'statuses' => MarketOrderStatus::cases(),
        ]);
    }

    public function show(Request $request, MarketplaceOrder $order, WholesaleManager $wholesale): View
    {
        $order->load(['buyer', 'vendor', 'product', 'inventory']);

        // Delivered credentials, for investigation only. Viewing them is audited.
        $credentials = $order->inventory ? $order->inventory->revealCredentials() : [];
        if ($credentials !== []) {
            AuditLog::record($request->user(), 'marketplace.credentials_viewed', "order #{$order->id}");
        }

        // The real source: a wholesaler's actual name (admin-only) for imported
        // products, otherwise the vendor's display name.
        $source = $order->product?->isWholesale()
            ? 'Wholesale: '.$wholesale->label((string) $order->product->external_provider)
            : ('Vendor: '.($order->vendor?->display_name ?? '—'));

        return view('admin.marketplace.orders.show', [
            'order' => $order,
            'credentials' => $credentials,
            'source' => $source,
        ]);
    }
}
