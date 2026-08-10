<?php

namespace App\Models;

use App\Enums\EsimOrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'user_id', 'provider', 'transaction_id', 'provider_order_ref', 'esim_plan_id',
    'amount_paid', 'provider_cost', 'profit', 'status', 'failure_reason',
    'is_topup', 'topup_iccid', 'refund_pending', 'refund_processed',
    'provider_refunded', 'provider_refund_amount', 'completed_at',
])]
class EsimOrder extends Model
{
    protected function casts(): array
    {
        return [
            'amount_paid' => 'decimal:4',
            'provider_cost' => 'decimal:4',
            'profit' => 'decimal:4',
            'status' => EsimOrderStatus::class,
            'is_topup' => 'boolean',
            'refund_pending' => 'boolean',
            'refund_processed' => 'boolean',
            'provider_refunded' => 'boolean',
            'provider_refund_amount' => 'decimal:4',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<EsimPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(EsimPlan::class, 'esim_plan_id');
    }

    /** @return HasOne<EsimProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(EsimProfile::class);
    }

    /** @return MorphMany<Transaction, $this> */
    public function transactions(): MorphMany
    {
        return $this->morphMany(Transaction::class, 'reference');
    }
}
