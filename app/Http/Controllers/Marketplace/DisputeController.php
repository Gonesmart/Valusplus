<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\MarketplaceOrder;
use App\Services\Marketplace\DisputeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Buyer-side dispute (MASTER §17). A buyer opens a dispute against their own
 * order inside the protection window; opening it freezes the vendor's earning
 * until an admin resolves it. The order's existence is never confirmed to a
 * non-owner (404, not 403).
 */
class DisputeController extends Controller
{
    public function __construct(private readonly DisputeService $disputes) {}

    public function store(Request $request, MarketplaceOrder $order): RedirectResponse
    {
        if (! config('marketplace.feature_enabled')) {
            throw new NotFoundHttpException;
        }

        if ((int) $order->buyer_id !== (int) Auth::id()) {
            throw new NotFoundHttpException;
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        try {
            $this->disputes->open($order, Auth::user(), $data['reason']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('marketplace.purchases.show', $order)
            ->with('status', 'Your dispute has been opened. Our team will review it shortly.');
    }
}
