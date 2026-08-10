<?php

namespace App\Models;

use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'display_name', 'status', 'tier', 'qualifying_sales_ngn',
    'approved_by', 'approved_at',
])]
class Vendor extends Model
{
    protected function casts(): array
    {
        return [
            'status' => VendorStatus::class,
            'tier' => VendorTier::class,
            'qualifying_sales_ngn' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<MarketplaceProduct, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(MarketplaceProduct::class);
    }

    /** @return HasMany<MarketplaceOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(MarketplaceOrder::class);
    }

    public function isActive(): bool
    {
        return $this->status === VendorStatus::Active;
    }
}
