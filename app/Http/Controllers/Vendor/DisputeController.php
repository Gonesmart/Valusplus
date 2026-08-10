<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * A vendor's view of disputes raised against their orders (MASTER §17), read
 * only. Only an admin resolves a dispute; the vendor sees the reason and status
 * so they know an earning is frozen. Scoped to this vendor's own disputes.
 */
class DisputeController extends Controller
{
    public function index(): View
    {
        $vendor = Auth::user()->vendor;

        return view('vendor.disputes', [
            'disputes' => $vendor->disputes()
                ->with('order.product')
                ->latest()
                ->paginate(20),
        ]);
    }
}
