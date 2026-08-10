<?php

namespace App\Services\Marketplace;

use App\Enums\InventoryStatus;
use App\Enums\MarketOrderStatus;
use App\Models\AuditLog;
use App\Models\MarketplaceOrder;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;

/**
 * Refunds a marketplace order (MASTER §13/§17). The buyer is made whole in the
 * currency they paid (their USD wallet), the order becomes Refunded (which
 * revokes credential access, see MarketOrderStatus::grantsCredentialAccess),
 * and the sold account is retired, never resold, because the buyer has already
 * seen its credentials. If the order had already released, the vendor's
 * standing is recomputed so a refunded sale stops counting toward their tier.
 *
 * Idempotent: the order row is locked and guarded on `refund_processed`, so a
 * double call can never refund the buyer twice.
 */
class MarketplaceRefundService
{
    public function __construct(
        private readonly WalletService $wallet,
        private readonly VendorService $vendors,
    ) {}

    public function refund(MarketplaceOrder $order, ?User $admin = null, string $reason = 'Marketplace order refunded'): MarketplaceOrder
    {
        return DB::transaction(function () use ($order, $admin, $reason) {
            $locked = MarketplaceOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->refund_processed) {
                return $locked; // already refunded, never double-refund
            }

            $buyer = User::query()->findOrFail($locked->buyer_id);

            $this->wallet->refund(
                user: $buyer,
                amount: (float) $locked->amount_usd,
                description: "Marketplace refund: order #{$locked->id}",
                reference: $locked,
            );

            $wasReleased = $locked->status === MarketOrderStatus::Released;

            $locked->update([
                'status' => MarketOrderStatus::Refunded,
                'refund_processed' => true,
            ]);

            // Retire the account: the buyer saw its credentials, so it can never
            // be sold again. Refunded (not Available) so no other buyer gets it.
            if ($locked->inventory) {
                $locked->inventory->update(['status' => InventoryStatus::Refunded]);
            }

            // A refunded sale must stop counting toward the vendor's tier.
            if ($wasReleased) {
                $this->vendors->recomputeStanding($locked->vendor);
            }

            AuditLog::record($admin, 'marketplace.refunded', "order #{$locked->id}: {$reason}");

            return $locked;
        });
    }
}
