<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['service_id', 'country_id', 'cost', 'user_price', 'markup_value', 'markup_type', 'last_synced_at'])]
class ServicePricing extends Model
{
    // Migration table is `service_pricing` (singular) — Eloquent's default
    // pluralization would otherwise guess `service_pricings`.
    protected $table = 'service_pricing';

    protected function casts(): array
    {
        return [
            'cost' => 'decimal:4',
            'user_price' => 'decimal:4',
            'markup_value' => 'decimal:2',
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<Country, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }
}
