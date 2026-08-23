<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'user_id', 'provider', 'provider_order_id', 'service_id', 'country_id',
    'phone_number', 'cost', 'user_price', 'profit', 'status', 'code', 'full_code',
    'expires_at', 'refund_pending', 'refund_processed', 'provider_refunded',
    'provider_refund_amount', 'provider_cancelled', 'user_cancelled', 'cancelled_at',
])]
class Order extends Model
{
    protected function casts(): array
    {
        return [
            'cost' => 'decimal:4',
            'user_price' => 'decimal:4',
            'profit' => 'decimal:4',
            'status' => OrderStatus::class,
            'expires_at' => 'datetime',
            'refund_pending' => 'boolean',
            'refund_processed' => 'boolean',
            'provider_refunded' => 'boolean',
            'provider_refund_amount' => 'decimal:4',
            'provider_cancelled' => 'boolean',
            'user_cancelled' => 'boolean',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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

    /** @return MorphMany<Transaction, $this> */
    public function transactions(): MorphMany
    {
        return $this->morphMany(Transaction::class, 'reference');
    }
}
