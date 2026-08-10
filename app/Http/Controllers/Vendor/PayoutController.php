<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Services\Marketplace\PayoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

/**
 * Vendor payouts (MASTER §16). A vendor requests a payout of their available
 * (released) NGN earnings; settlement is out-of-band and marked by an admin.
 * Strictly scoped to the signed-in vendor's own data.
 */
class PayoutController extends Controller
{
    public function __construct(private readonly PayoutService $payouts) {}

    public function index(): View
    {
        $vendor = Auth::user()->vendor;

        return view('vendor.payouts', [
            'vendor' => $vendor,
            'available' => $vendor->availableEarningsNgn(),
            'pending' => $vendor->pendingEarningsNgn(),
            'payouts' => $vendor->payouts()->latest()->paginate(15),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $vendor = Auth::user()->vendor;

        $data = $request->validate([
            'amount_ngn' => ['required', 'numeric', 'min:1'],
            'destination' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        try {
            $this->payouts->request($vendor, (float) $data['amount_ngn'], $data['destination']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return back()->with('status', 'Payout requested. We will process it shortly.');
    }
}
