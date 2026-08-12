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
    'image_path', 'external_image_url', 'preview_link', 'status', 'delivery_type',
    'terms', 'rejection_reason', 'reviewed_at',
    // Wholesale reselling: API-sourced products keep the wholesaler's cost + stock.
    'source', 'external_provider', 'external_id', 'cost_ngn',
    'external_in_stock', 'external_stock_count', 'external_synced_at',
])]
class MarketplaceProduct extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'price_ngn' => 'decimal:2',
            'cost_ngn' => 'decimal:2',
            'status' => ProductStatus::class,
            'reviewed_at' => 'datetime',
            'external_in_stock' => 'boolean',
            'external_stock_count' => 'integer',
            'external_synced_at' => 'datetime',
        ];
    }

    /** A wholesale (API-fulfilled) product rather than a manual vendor listing. */
    public function isWholesale(): bool
    {
        return $this->source === 'wholesale';
    }

    /**
     * Best display image: an uploaded file if present, else a remote URL
     * (wholesale imports carry the supplier's category icon), else null so the
     * view falls back to the placeholder icon.
     */
    public function imageUrl(): ?string
    {
        if ($this->image_path) {
            return \Illuminate\Support\Facades\Storage::disk('public')->url($this->image_path);
        }

        return $this->external_image_url ?: null;
    }

    /**
     * Stock available to buyers. A wholesale product carries no pre-stored
     * inventory (it's fetched on purchase), so it reports the synced upstream
     * stock; a manual product counts its available inventory rows.
     */
    public function stockCount(): int
    {
        if ($this->isWholesale()) {
            return $this->external_in_stock ? (int) ($this->external_stock_count ?? 0) : 0;
        }

        return $this->availableCount();
    }

    public function inStock(): bool
    {
        return $this->isWholesale() ? (bool) $this->external_in_stock : $this->availableCount() > 0;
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
