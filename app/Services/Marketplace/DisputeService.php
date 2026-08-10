<?php

namespace App\Services\Marketplace;

use App\Enums\DisputeStatus;
use App\Enums\MarketOrderStatus;
use App\Models\AuditLog;
use App\Models\MarketplaceDispute;
use App\Models\MarketplaceOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Buyer disputes (MASTER §17). A buyer may open one dispute per order while it
 * is still within the protection window. Opening a dispute freezes the order
 * (Held -> Disputed) so the release job leaves the vendor's earning untouched
 * until an admin decides. Resolution is either:
 *   - release: vendor favour, the earning clears now; or
 *   - refund:  buyer favour, the buyer is refunded + credential access revoked.
 */
class DisputeService
{
    public function __construct(
        private readonly VendorService $vendors,
        private readonly MarketplaceRefundService $refunds,
    ) {}

    /**
     * Open a dispute. Only the buyer of a Held order, inside the protection
     * window, and only if there is no active dispute already.
     */
    public function open(MarketplaceOrder $order, User $buyer, string $reason): MarketplaceDispute
    {
        return DB::transaction(function () use ($order, $buyer, $reason) {
            $locked = MarketplaceOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ((int) $locked->buyer_id !== (int) $buyer->id) {
                throw new InvalidArgumentException('You can only dispute your own order.');
            }

            if ($locked->status !== MarketOrderStatus::Held) {
                throw new RuntimeException('This order can no longer be disputed.');
            }

            if ($locked->protection_until !== null && $locked->protection_until->isPast()) {
                throw new RuntimeException('The buyer-protection window for this order has closed.');
            }

            $dispute = MarketplaceDispute::create([
                'order_id' => $locked->id,
                'buyer_id' => $locked->buyer_id,
                'vendor_id' => $locked->vendor_id,
                'status' => DisputeStatus::Open,
                'reason' => $reason,
            ]);

            $locked->update(['status' => MarketOrderStatus::Disputed]);

            return $dispute;
        });
    }

    /** Admin moves a dispute into review (optional intermediate state). */
    public function markUnderReview(MarketplaceDispute $dispute, User $admin): MarketplaceDispute
    {
        if (! $dispute->status->isActive()) {
            throw new RuntimeException('This dispute is already resolved.');
        }

        $dispute->update(['status' => DisputeStatus::UnderReview]);
        AuditLog::record($admin, 'marketplace.dispute.review', "dispute #{$dispute->id}");

        return $dispute;
    }

    /**
     * Resolve in the vendor's favour: the disputed order releases now, the
     * earning clears, and the sale counts toward the vendor's tier.
     */
    public function resolveForVendor(MarketplaceDispute $dispute, User $admin, ?string $notes = null): MarketplaceDispute
    {
        return DB::transaction(function () use ($dispute, $admin, $notes) {
            $locked = MarketplaceDispute::query()->lockForUpdate()->findOrFail($dispute->id);

            if (! $locked->status->isActive()) {
                throw new RuntimeException('This dispute is already resolved.');
            }

            $order = MarketplaceOrder::query()->lockForUpdate()->findOrFail($locked->order_id);

            if ($order->status === MarketOrderStatus::Disputed) {
                $order->update([
                    'status' => MarketOrderStatus::Released,
                    'released_at' => now(),
                ]);
                $this->vendors->recomputeStanding($order->vendor);
            }

            $locked->update([
                'status' => DisputeStatus::ResolvedRelease,
                'resolution_notes' => $notes,
                'resolved_by' => $admin->id,
                'resolved_at' => now(),
            ]);

            AuditLog::record($admin, 'marketplace.dispute.resolved_release', "dispute #{$locked->id}, order #{$order->id}");

            return $locked;
        });
    }

    /**
     * Resolve in the buyer's favour: refund the buyer (full wallet amount) and
     * revoke credential access via the refund service.
     */
    public function resolveForBuyer(MarketplaceDispute $dispute, User $admin, ?string $notes = null): MarketplaceDispute
    {
        return DB::transaction(function () use ($dispute, $admin, $notes) {
            $locked = MarketplaceDispute::query()->lockForUpdate()->findOrFail($dispute->id);

            if (! $locked->status->isActive()) {
                throw new RuntimeException('This dispute is already resolved.');
            }

            $order = MarketplaceOrder::query()->findOrFail($locked->order_id);
            $this->refunds->refund($order, $admin, "dispute #{$locked->id} resolved for buyer");

            $locked->update([
                'status' => DisputeStatus::ResolvedRefund,
                'resolution_notes' => $notes,
                'resolved_by' => $admin->id,
                'resolved_at' => now(),
            ]);

            AuditLog::record($admin, 'marketplace.dispute.resolved_refund', "dispute #{$locked->id}, order #{$order->id}");

            return $locked;
        });
    }
}
