<?php

namespace App\Http\Controllers\Marketplace;

use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\OutOfStockException;
use App\Http\Controllers\Controller;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Services\Marketplace\MarketplaceOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Buyer-side marketplace orders: purchase, "My Purchases", and the secure
 * credential reveal. Credential access is the security-critical path (MASTER
 * §9): only the buyer of a completed, non-reversed order may reveal the account,
 * enforced here on every request. Credentials never appear anywhere else.
 */
class OrderController extends Controller
{
    public function __construct(private readonly MarketplaceOrderService $orders) {}

    public function buy(MarketplaceProduct $product): RedirectResponse
    {
        $this->assertEnabled();

        try {
            $order = $this->orders->purchase(Auth::user(), $product);
        } catch (InsufficientBalanceException) {
            return back()->with('error', 'Your wallet balance is too low. Please fund your wallet.');
        } catch (OutOfStockException $e) {
            return back()->with('error', $e->getMessage() ?: 'Sorry, this product just sold out.');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('marketplace.purchases.show', $order)
            ->with('status', 'Purchase complete. Your account details are below.');
    }

    public function index(): View
    {
        $this->assertEnabled();

        $orders = MarketplaceOrder::query()
            ->where('buyer_id', Auth::id())
            ->with(['product.vendor'])
            ->latest()
            ->paginate(15);

        return view('marketplace.purchases', ['orders' => $orders]);
    }

    public function show(MarketplaceOrder $order): View
    {
        $order = $this->assertOwnedPurchase($order);

        // Credentials are revealed ONLY for an active (non-reversed) purchase.
        $credentials = $order->status->grantsCredentialAccess() && $order->inventory
            ? $order->inventory->revealCredentials()
            : [];

        return view('marketplace.purchase', [
            'order' => $order,
            'credentials' => $credentials,
        ]);
    }

    /**
     * Load the order, verify it belongs to the signed-in buyer. 404 (not 403)
     * so an order's existence is never confirmed to a stranger.
     */
    private function assertOwnedPurchase(MarketplaceOrder $order): MarketplaceOrder
    {
        $this->assertEnabled();

        if ((int) $order->buyer_id !== (int) Auth::id()) {
            throw new NotFoundHttpException;
        }

        return $order->load(['product.vendor', 'inventory']);
    }

    private function assertEnabled(): void
    {
        if (! config('marketplace.feature_enabled')) {
            throw new NotFoundHttpException;
        }
    }
}
