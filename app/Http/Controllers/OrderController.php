<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\Provider;
use App\Exceptions\InsufficientBalanceException;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Services\OrderService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'country_id' => ['required', 'integer', 'exists:countries,id'],
        ]);

        $service = Service::findOrFail($validated['service_id']);
        $country = Country::findOrFail($validated['country_id']);

        try {
            $order = $this->orders->purchaseNumber($request->user(), $service, $country);
        } catch (InsufficientBalanceException) {
            return back()->with('error', 'Insufficient wallet balance, please fund your wallet first.');
        } catch (Throwable $e) {
            // The raw provider message (which names the real supplier) is only
            // logged, never shown. The user sees a panel-appropriate message
            // via the masked display label, never "SMSPool"/"Get A Text".
            report($e);

            $label = Provider::displayName($service->provider);

            return back()->with('error', "{$label} numbers are temporarily unavailable. If your wallet was charged, it has already been refunded automatically. Please try again.");
        }

        return redirect()->route('orders.show', $order);
    }

    public function show(Order $order): View
    {
        $this->authorize('view', $order);

        $order->load(['service', 'country']);

        return view('orders.show', [
            'order' => $order,
            'canCancel' => $this->cancellationBlockReason($order) === null,
            // When cancel is blocked ONLY because the 5-minute wait hasn't
            // elapsed, the moment it becomes available, so the button can enable
            // itself client-side without a refresh. Null otherwise.
            'cancelAvailableAt' => $this->cancelAvailableAt($order),
        ]);
    }

    public function cancel(Order $order): RedirectResponse
    {
        $this->authorize('view', $order);

        if ($reason = $this->cancellationBlockReason($order)) {
            return back()->with('error', $reason);
        }

        // Customer-initiated: marks user_cancelled = true, cancels at the
        // provider (provider_cancelled), and refunds in full.
        $this->orders->cancelOrder($order, 'Cancelled by customer.', byCustomer: true);

        return back()->with('status', 'Cancelled successfully, your wallet has been refunded.');
    }

    /** How long a number must be pending before the customer may cancel it. */
    private const CANCEL_AFTER_MINUTES = 5;

    /**
     * Server-side source of truth for cancel eligibility, the Blade button
     * only mirrors this, it never enforces it. Null means eligible.
     */
    private function cancellationBlockReason(Order $order): ?string
    {
        // Once a code arrives the order is Completed (terminal), so Pending
        // means no code, exactly when a cancel makes sense.
        if ($order->status !== OrderStatus::Pending) {
            return 'Only pending orders can be cancelled.';
        }

        if ($order->code) {
            return 'A code has already arrived for this number.';
        }

        if ($order->created_at->gt(now()->subMinutes(self::CANCEL_AFTER_MINUTES))) {
            return 'You can cancel this order once it has been pending for at least 5 minutes.';
        }

        if ($this->recentCancellationCount($order) >= 3) {
            return "You've reached the limit of 3 cancellations per hour. Please try again shortly.";
        }

        return null;
    }

    /**
     * The instant the cancel button should become available, when the ONLY
     * thing blocking cancellation is the 5-minute wait. Null when the order is
     * fundamentally ineligible (not pending, already has a code, or the hourly
     * cancel limit is hit), so the button never appears in those cases.
     */
    private function cancelAvailableAt(Order $order): ?\Illuminate\Support\Carbon
    {
        if ($order->status !== OrderStatus::Pending || $order->code) {
            return null;
        }

        if ($this->recentCancellationCount($order) >= 3) {
            return null;
        }

        return $order->created_at->copy()->addMinutes(self::CANCEL_AFTER_MINUTES);
    }

    private function recentCancellationCount(Order $order): int
    {
        return Order::query()
            ->where('user_id', $order->user_id)
            ->where('status', OrderStatus::Cancelled)
            ->where('cancelled_at', '>=', now()->subHour())
            ->count();
    }

    public function status(Order $order): JsonResponse
    {
        $this->authorize('view', $order);

        $order = $this->orders->checkOrderStatus($order);

        return response()->json([
            'status' => $order->status->value,
            'code' => $order->code,
            'full_code' => $order->full_code,
            'refund_processed' => $order->refund_processed,
        ]);
    }

    public function index(Request $request): View
    {
        // Clears the sidebar "new purchases" badge.
        $request->user()->markSectionSeen('orders');

        /** @var LengthAwarePaginator $orders */
        $orders = $request->user()->orders()
            ->with(['service', 'country'])
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search');
                $q->where(fn ($sub) => $sub->where('phone_number', 'like', "%{$term}%")
                    ->orWhereHas('service', fn ($s) => $s->where('name', 'like', "%{$term}%")));
            })
            ->when($request->filled('status'), function ($q) use ($request) {
                $q->where('status', $request->string('status'));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('orders.index', [
            'orders' => $orders,
            'statuses' => OrderStatus::cases(),
        ]);
    }
}
