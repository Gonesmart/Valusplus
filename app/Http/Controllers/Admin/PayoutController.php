<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\VendorPayout;
use App\Services\Marketplace\PayoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Admin processing of vendor payout requests (MASTER §16). Settlement is
 * out-of-band (bank transfer); the admin records the outcome here. We never
 * auto-pay. Rejecting a request returns the reserved amount to the vendor's
 * available balance.
 */
class PayoutController extends Controller
{
    public function __construct(private readonly PayoutService $payouts) {}

    public function index(Request $request): View
    {
        $status = (string) $request->input('status', 'requested');

        $query = VendorPayout::query()->with('vendor.user')->latest();

        if (PayoutStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        return view('admin.marketplace.payouts', [
            'payouts' => $query->paginate(20)->withQueryString(),
            'status' => $status,
            'kpiRequested' => VendorPayout::where('status', PayoutStatus::Requested)->count(),
            'kpiRequestedNgn' => (float) VendorPayout::where('status', PayoutStatus::Requested)->sum('amount_ngn'),
        ]);
    }

    public function markPaid(Request $request, VendorPayout $payout): RedirectResponse
    {
        $data = $request->validate(['admin_notes' => ['nullable', 'string', 'max:1000']]);

        try {
            $this->payouts->markPaid($payout, $request->user(), $data['admin_notes'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Payout marked as paid.');
    }

    public function reject(Request $request, VendorPayout $payout): RedirectResponse
    {
        $data = $request->validate(['admin_notes' => ['nullable', 'string', 'max:1000']]);

        try {
            $this->payouts->reject($payout, $request->user(), $data['admin_notes'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Payout rejected; the amount is back in the vendor balance.');
    }
}
