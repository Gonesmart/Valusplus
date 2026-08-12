<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A wholesaler product in staging: synced catalogue data plus its import state
 * (imported / excluded) and the link to the live marketplace product once an
 * admin imports it. Never shown to customers.
 */
#[Fillable([
    'provider', 'external_id', 'category_external_id', 'name', 'cost_ngn',
    'stock_count', 'in_stock', 'min_order', 'max_order', 'is_imported',
    'is_excluded', 'product_id', 'synced_at',
])]
class WholesaleProduct extends Model
{
    protected function casts(): array
    {
        return [
            'cost_ngn' => 'decimal:2',
            'stock_count' => 'integer',
            'in_stock' => 'boolean',
            'min_order' => 'integer',
            'max_order' => 'integer',
            'is_imported' => 'boolean',
            'is_excluded' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<MarketplaceProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(MarketplaceProduct::class, 'product_id');
    }

    /** @return BelongsTo<WholesaleCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(WholesaleCategory::class, 'category_external_id', 'external_id')
            ->where('provider', $this->provider);
    }
}
