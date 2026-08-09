<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'canonical_service_id', 'category', 'provider', 'provider_service_code', 'is_active', 'last_synced_at'])]
class Service extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CanonicalService, $this> */
    public function canonicalService(): BelongsTo
    {
        return $this->belongsTo(CanonicalService::class);
    }

    /** @return HasMany<ServicePricing, $this> */
    public function pricing(): HasMany
    {
        return $this->hasMany(ServicePricing::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
