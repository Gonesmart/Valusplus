<?php

namespace App\Services\Marketplace;

use App\Enums\InventoryStatus;
use App\Enums\MarketOrderStatus;
use App\Enums\ProductStatus;
use App\Enums\TransactionType;
use App\Exceptions\OutOfStockException;
use App\Exceptions\WholesaleException;
use App\Models\MarketplaceInventory;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceProduct;
use App\Models\User;
use App\Services\PricingCalculator;
use App\Services\WalletService;
use App\Services\Wholesale\WholesaleManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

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
        private readonly WholesaleManager $wholesale,
        private readonly MarketplaceRefundService $refunds,
    ) {}

    public function purchase(User $buyer, MarketplaceProduct $product): MarketplaceOrder
    {
        if ($product->status !== ProductStatus::Active) {
            throw new OutOfStockException('This product is not available.');
        }

        // Wholesale (API-fulfilled) products deliver via an external call, which
        // must never happen under a DB lock, they take a separate path.
        if ($product->isWholesale()) {
            return $this->purchaseWholesale($buyer, $product);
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

    /**
     * Wholesale fulfilment. Follows the SMS OrderService pattern: debit + create
     * the order and COMMIT first, then call the wholesaler OUTSIDE any lock. On
     * success the delivered credentials are written to an encrypted inventory
     * row and revealed like a manual sale. On any failure the buyer is refunded
     * (never a stranded debit); a network failure mid-purchase is flagged
     * `provider_uncertain` for the admin to reconcile the possibly-charged item.
     */
    private function purchaseWholesale(User $buyer, MarketplaceProduct $product): MarketplaceOrder
    {
        if (! $product->inStock()) {
            throw new OutOfStockException('This product is sold out.');
        }

        $amountNgn = (float) $product->price_ngn;
        $amountUsd = $this->pricing->convertNgnToUsd($amountNgn);

        if ($amountUsd <= 0) {
            throw new OutOfStockException('This product is temporarily unavailable.');
        }

        $protectionHours = (int) config('marketplace.protection_hours', 48);

        // Debit + order in one transaction, then COMMIT before the external call.
        // The supply vendor never earns (vendor_net 0); the platform keeps the
        // full amount and our real cost is the product's cost_ngn.
        $order = DB::transaction(function () use ($buyer, $product, $amountNgn, $amountUsd, $protectionHours) {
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
                'inventory_id' => null,
                'amount_ngn' => $amountNgn,
                'amount_usd' => $amountUsd,
                'commission_ngn' => $amountNgn,
                'vendor_net_ngn' => 0,
                'status' => MarketOrderStatus::Held,
                'protection_until' => now()->addHours($protectionHours),
                'external_provider' => $product->external_provider,
            ]);

            $debit->reference()->associate($order)->save();

            return $order;
        });

        try {
            $result = $this->wholesale->driver((string) $product->external_provider)
                ->purchase((string) $product->external_id, 1);
        } catch (WholesaleException $e) {
            if ($e->uncertain) {
                $order->update(['provider_uncertain' => true]);
                Log::critical('wholesale.purchase_uncertain', [
                    'order_id' => $order->id,
                    'provider' => $product->external_provider,
                    'external_id' => $product->external_id,
                    'message' => $e->getMessage(),
                ]);
            }

            $this->refunds->refund($order, null, 'Wholesale delivery failed: '.$e->getMessage());

            throw new OutOfStockException($e->outOfStock
                ? 'Sorry, this product just sold out.'
                : 'Sorry, this product is unavailable right now. You have been refunded.');
        } catch (Throwable $e) {
            $this->refunds->refund($order, null, 'Wholesale delivery error: '.$e->getMessage());

            throw new OutOfStockException('Sorry, this product is unavailable right now. You have been refunded.');
        }

        $item = MarketplaceInventory::create([
            'product_id' => $product->id,
            'status' => InventoryStatus::Sold,
            'credentials_blob' => $result->firstCredential(),
            'order_id' => $order->id,
            'sold_at' => now(),
            'rights_attested' => true,
        ]);

        $order->update([
            'inventory_id' => $item->id,
            'external_order_id' => $result->externalOrderId,
            'delivered_at' => now(),
        ]);

        return $order->refresh();
    }
}
