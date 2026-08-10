<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * A vendor's own sales (MASTER §3). Scoped strictly to this vendor's orders; a
 * vendor never sees another vendor's sales. The buyer's delivered credentials
 * belong to the buyer and are never shown to the vendor here.
 */
class SalesController extends Controller
{
    public function index(): View
    {
        $vendor = Auth::user()->vendor;

        $orders = $vendor->orders()
            ->with('product')
            ->latest()
            ->paginate(20);

        return view('vendor.sales', [
            'orders' => $orders,
            'totalHeldNgn' => (float) $vendor->orders()->where('status', 'held')->sum('vendor_net_ngn'),
        ]);
    }
}
