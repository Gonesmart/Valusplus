<?php

namespace App\Models;

use App\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'vendor_id', 'category_id', 'name', 'slug', 'description', 'price_ngn',
    'image_path', 'preview_link', 'status', 'delivery_type', 'terms',
    'rejection_reason', 'reviewed_at',
])]
class MarketplaceProduct extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'price_ngn' => 'decimal:2',
            'status' => ProductStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<MarketplaceCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MarketplaceCategory::class, 'category_id');
    }

    /** @return HasMany<MarketplaceInventory, $this> */
    public function inventory(): HasMany
    {
        return $this->hasMany(MarketplaceInventory::class, 'product_id');
    }

    /** @return HasMany<MarketplaceOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(MarketplaceOrder::class, 'product_id');
    }

    /** @param  Builder<MarketplaceProduct>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', ProductStatus::Active);
    }

    public function availableCount(): int
    {
        return $this->inventory()->where('status', \App\Enums\InventoryStatus::Available)->count();
    }
}
