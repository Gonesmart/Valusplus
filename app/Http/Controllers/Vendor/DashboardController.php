<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Vendor dashboard home (MASTER §3). Gated by the `vendor` middleware, so only
 * an approved, active vendor reaches it. Everything shown is scoped to THIS
 * vendor, a vendor never sees another vendor's data.
 */
class DashboardController extends Controller
{
    public function index(): View
    {
        $vendor = Auth::user()->vendor;

        return view('vendor.dashboard', [
            'vendor' => $vendor,
        ]);
    }
}
