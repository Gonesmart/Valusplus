<?php

namespace App\Models;

use App\Enums\MarketOrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'buyer_id', 'vendor_id', 'product_id', 'inventory_id', 'amount_ngn',
    'amount_usd', 'commission_ngn', 'vendor_net_ngn', 'status',
    'protection_until', 'delivered_at', 'released_at', 'refund_processed',
    'external_provider', 'external_order_id', 'provider_uncertain',
])]
class MarketplaceOrder extends Model
{
    protected function casts(): array
    {
        return [
            'amount_ngn' => 'decimal:2',
            'amount_usd' => 'decimal:4',
            'commission_ngn' => 'decimal:2',
            'vendor_net_ngn' => 'decimal:2',
            'status' => MarketOrderStatus::class,
            'protection_until' => 'datetime',
            'delivered_at' => 'datetime',
            'released_at' => 'datetime',
            'refund_processed' => 'boolean',
            'provider_uncertain' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<MarketplaceProduct, $this>
     *
     * withTrashed: a buyer's purchase history must still resolve the product
     * name/image even after the vendor deletes (soft-deletes) the product.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(MarketplaceProduct::class, 'product_id')->withTrashed();
    }

    /** @return BelongsTo<MarketplaceInventory, $this> */
    public function inventory(): BelongsTo
    {
        return $this->belongsTo(MarketplaceInventory::class, 'inventory_id');
    }

    /** @return MorphMany<Transaction, $this> */
    public function transactions(): MorphMany
    {
        return $this->morphMany(Transaction::class, 'reference');
    }
}
