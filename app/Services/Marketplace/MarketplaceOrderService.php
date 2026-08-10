<?php

namespace App\Services\Marketplace;

use App\Enums\InventoryStatus;
use App\Enums\MarketOrderStatus;
use App\Enums\ProductStatus;
use App\Enums\TransactionType;
use App\Exceptions\OutOfStockException;
use App\Models\MarketplaceInventory;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\User;
use App\Services\PricingCalculator;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The marketplace purchase engine (MASTER §10/§12-13). A wallet purchase
 * allocates one account and delivers it atomically:
 *
 *  - The whole thing runs in ONE DB transaction (unlike the SMS/eSIM flows,
 *    there is NO external HTTP here, only the internal wallet, so it is correct
 *    and safest to hold the inventory row lock across the debit).
 *  - It row-locks a single Available inventory item, so two concurrent buyers
 *    can never receive the same account (MASTER §10).
 *  - It debits the buyer's USD wallet through WalletService (one ledger row).
 *    If the balance is insufficient the whole transaction rolls back, no
 *    stranded debit, no half-sold item.
 *  - The order lands Held: the buyer has the account immediately, while the
 *    vendor's earning is held through the buyer-protection window (released in
 *    Phase 2). Marketplace amounts are NGN-canonical (to match tier
 *    thresholds); the buyer pays the USD equivalent.
 */
class MarketplaceOrderService
{
    public function __construct(
        private readonly WalletService $wallet,
        private readonly PricingCalculator $pricing,
    ) {}

    public function purchase(User $buyer, MarketplaceProduct $product): MarketplaceOrder
    {
        if ($product->status !== ProductStatus::Active) {
            throw new OutOfStockException('This product is not available.');
        }

        // A vendor cannot buy their own listing.
        if ((int) $product->vendor->user_id === (int) $buyer->id) {
            throw new InvalidArgumentException('You cannot buy your own product.');
        }

        $amountNgn = (float) $product->price_ngn;
        $amountUsd = $this->pricing->convertNgnToUsd($amountNgn);

        if ($amountUsd <= 0) {
            throw new OutOfStockException('This product is temporarily unavailable.');
        }

        $tier = $product->vendor->tier;
        $commissionNgn = round($amountNgn * $tier->feePercent() / 100, 2);
        $vendorNetNgn = round($amountNgn - $commissionNgn, 2);
        $protectionHours = (int) config('marketplace.protection_hours', 48);

        return DB::transaction(function () use ($buyer, $product, $amountNgn, $amountUsd, $commissionNgn, $vendorNetNgn, $protectionHours) {
            // Claim exactly one available account under a row lock.
            $item = MarketplaceInventory::query()
                ->where('product_id', $product->id)
                ->where('status', InventoryStatus::Available)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($item === null) {
                throw new OutOfStockException('This product is sold out.');
            }

            // Debit the buyer. Insufficient balance throws and rolls the whole
            // transaction back (the item stays available, no order is created).
            $debit = $this->wallet->debit(
                user: $buyer,
                amount: $amountUsd,
                type: TransactionType::Purchase,
                description: "Marketplace: {$product->name}",
            );

            $order = MarketplaceOrder::create([
                'buyer_id' => $buyer->id,
                'vendor_id' => $product->vendor_id,
                'product_id' => $product->id,
                'inventory_id' => $item->id,
                'amount_ngn' => $amountNgn,
                'amount_usd' => $amountUsd,
                'commission_ngn' => $commissionNgn,
                'vendor_net_ngn' => $vendorNetNgn,
                'status' => MarketOrderStatus::Held,
                'protection_until' => now()->addHours($protectionHours),
                'delivered_at' => now(),
            ]);

            $item->update([
                'status' => InventoryStatus::Sold,
                'order_id' => $order->id,
                'sold_at' => now(),
            ]);

            $debit->reference()->associate($order)->save();

            return $order;
        });
    }
}
