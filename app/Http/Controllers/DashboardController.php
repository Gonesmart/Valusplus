<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The dashboard/storefront itself is served by StorefrontController (the old
 * per-provider "server" tabs were retired in favour of one unified catalogue).
 * All that remains here is the live "Recent SMS Orders" panel's poll endpoint.
 */
class DashboardController extends Controller
{
    /**
     * Polled by the storefront's "Recent SMS Orders" panel to keep it live
     * without a full page reload.
     */
    public function recentOrders(Request $request): View
    {
        $orders = $request->user()->orders()->with(['service', 'country'])->latest()->limit(6)->get();

        return view('dashboard.partials.recent-orders', ['recentOrders' => $orders]);
    }
}
