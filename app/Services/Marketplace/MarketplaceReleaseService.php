<?php

namespace App\Services\Marketplace;

use App\Enums\MarketOrderStatus;
use App\Models\MarketplaceOrder;
use Illuminate\Support\Facades\DB;

/**
 * Clears the buyer-protection hold (MASTER §13). Once an order's protection
 * window has elapsed and no dispute is active, the vendor's earning is
 * Released: it moves out of "pending" into the vendor's available balance, and
 * the sale counts toward their qualifying-sales tier.
 *
 * This runs browser-independently (scheduled, see `marketplace:release`) so a
 * release never depends on anyone having a page open. Every release is
 * idempotent: the order row is locked and re-checked as Held before it flips,
 * so running the job twice can never release the same order twice or double
 * count a sale.
 */
class MarketplaceReleaseService
{
    public function __construct(private readonly VendorService $vendors) {}

    /**
     * Release every eligible order. Eligible = Held, protection window elapsed,
     * and (belt and suspenders) no active dispute. Returns the number released.
     */
    public function releaseDue(int $limit = 200): int
    {
        $due = MarketplaceOrder::query()
            ->where('status', MarketOrderStatus::Held)
            ->whereNotNull('protection_until')
            ->where('protection_until', '<=', now())
            ->orderBy('protection_until')
            ->limit($limit)
            ->pluck('id');

        $released = 0;

        foreach ($due as $id) {
            if ($this->releaseOrder($id)) {
                $released++;
            }
        }

        return $released;
    }

    /**
     * Release a single order by id. Locks the row, guards that it is still Held
     * and not blocked by an active dispute, flips it to Released, and recomputes
     * the vendor's standing. Returns false (no-op) if it was not releasable.
     */
    public function releaseOrder(int $orderId): bool
    {
        return DB::transaction(function () use ($orderId) {
            $order = MarketplaceOrder::query()->lockForUpdate()->find($orderId);

            if ($order === null || $order->status !== MarketOrderStatus::Held) {
                return false;
            }

            // An active dispute freezes the earning even past the window.
            // (Opening a dispute already flips the order off Held, this is a
            // second guard in case that ever changes.)
            $hasActiveDispute = \App\Models\MarketplaceDispute::query()
                ->where('order_id', $order->id)
                ->whereIn('status', [\App\Enums\DisputeStatus::Open, \App\Enums\DisputeStatus::UnderReview])
                ->exists();

            if ($hasActiveDispute) {
                return false;
            }

            $order->update([
                'status' => MarketOrderStatus::Released,
                'released_at' => now(),
            ]);

            $this->vendors->recomputeStanding($order->vendor);

            return true;
        });
    }
}
