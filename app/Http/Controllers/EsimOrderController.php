<?php

namespace App\Http\Controllers;

use App\Enums\EsimOrderStatus;
use App\Exceptions\EsimUnavailableException;
use App\Exceptions\InsufficientBalanceException;
use App\Models\EsimOrder;
use App\Models\EsimPlan;
use App\Services\Esim\EsimOrderService;
use App\Services\Esim\EsimPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Customer eSIM orders: buy a plan, view "My eSIMs", poll a provisioning order,
 * see installation data, top up, and cancel. All money goes through
 * EsimOrderService; this controller only shapes requests/responses and enforces
 * ownership. Provider names are never surfaced (masked by EsimProvider).
 */
class EsimOrderController extends Controller
{
    public function __construct(
        private readonly EsimOrderService $orders,
        private readonly EsimPricing $pricing,
    ) {}

    public function buy(EsimPlan $plan): RedirectResponse
    {
        $this->assertEnabled();

        try {
            $order = $this->orders->purchase(Auth::user(), $plan);
        } catch (InsufficientBalanceException) {
            return back()->with('error', 'Your wallet balance is too low for this eSIM. Please fund your wallet.');
        } catch (EsimUnavailableException) {
            return back()->with('error', 'This eSIM is temporarily unavailable. Please try another plan.');
        }

        return redirect()->route('esim.orders.show', $order)
            ->with('status', $order->status === EsimOrderStatus::Completed
                ? 'Your eSIM is ready. Scan the QR code to install it.'
                : 'Payment received. Your eSIM is being provisioned, this can take up to a minute.');
    }

    public function index(): View
    {
        $this->assertEnabled();

        $orders = EsimOrder::query()
            ->where('user_id', Auth::id())
            ->where('is_topup', false)
            ->with(['plan', 'profile'])
            ->latest()
            ->paginate(15);

        return view('esim.my-esims', ['orders' => $orders]);
    }

    public function show(EsimOrder $order): View
    {
        $this->assertOwned($order);

        // A still-provisioning order is refreshed on load (best-effort) so the
        // customer sees the profile as soon as it's allocated.
        if ($order->status === EsimOrderStatus::Provisioning) {
            $order = $this->orders->checkOrderStatus($order)->load('plan', 'profile');
        } else {
            $order->load('plan', 'profile');
        }

        $topupPlans = $order->plan?->supports_topup
            ? EsimPlan::query()->active()
                ->where('provider', $order->provider)
                ->where('supports_topup', true)
                ->orderBy('provider_cost')
                ->limit(12)
                ->get()
            : collect();

        return view('esim.show-order', [
            'order' => $order,
            'profile' => $order->profile,
            'topupPlans' => $topupPlans,
            'pricing' => $this->pricing,
        ]);
    }

    /**
     * JSON status poll for the provisioning spinner (Blade + polling, matching
     * the SMS dashboard pattern). Never returns provider-identifying data.
     */
    public function status(EsimOrder $order): JsonResponse
    {
        $this->assertOwned($order);

        if ($order->status === EsimOrderStatus::Provisioning) {
            $order = $this->orders->checkOrderStatus($order);
        }

        $order->load('profile');

        return response()->json([
            'status' => $order->status->value,
            'label' => $order->status->customerLabel(),
            'ready' => $order->status === EsimOrderStatus::Completed,
            'iccid' => $order->profile?->iccid,
        ]);
    }

    public function topup(EsimOrder $order, EsimPlan $plan): RedirectResponse
    {
        $this->assertOwned($order);

        if ($order->status !== EsimOrderStatus::Completed || $order->profile === null) {
            return back()->with('error', 'This eSIM cannot be topped up yet.');
        }

        try {
            $this->orders->topUp(Auth::user(), $order->profile, $plan);
        } catch (InsufficientBalanceException) {
            return back()->with('error', 'Your wallet balance is too low for this top-up. Please fund your wallet.');
        } catch (EsimUnavailableException) {
            return back()->with('error', 'This top-up is temporarily unavailable.');
        }

        return redirect()->route('esim.orders.show', $order)
            ->with('status', 'Top-up applied. Your data allowance has been extended.');
    }

    public function cancel(EsimOrder $order): RedirectResponse
    {
        $this->assertOwned($order);

        if (! in_array($order->status, [EsimOrderStatus::Provisioning, EsimOrderStatus::Pending], true)) {
            return back()->with('error', 'This eSIM can no longer be cancelled.');
        }

        $this->orders->cancel($order, 'Cancelled by customer before activation.');

        return redirect()->route('esim.orders.index')
            ->with('status', 'Your eSIM order was cancelled and refunded.');
    }

    private function assertOwned(EsimOrder $order): void
    {
        $this->assertEnabled();

        // 404 (not 403) so an order's existence isn't confirmed to a stranger.
        if ((int) $order->user_id !== (int) Auth::id()) {
            throw new NotFoundHttpException;
        }
    }

    private function assertEnabled(): void
    {
        if (! config('esim.feature_enabled')) {
            throw new NotFoundHttpException;
        }
    }
}
