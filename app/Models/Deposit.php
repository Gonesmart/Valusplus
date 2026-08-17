<?php

namespace App\Models;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'user_id', 'gateway', 'gateway_reference', 'amount_ngn', 'fee_ngn',
    'net_amount_ngn', 'rate_applied', 'amount_usd', 'method', 'status', 'meta',
    'provider_payment_id', 'pay_currency', 'pay_address', 'pay_amount',
    'actually_paid', 'parent_payment_id', 'purchase_id', 'expiration_estimate_date',
    'receipt_path', 'reviewed_at', 'reviewed_by',
])]
class Deposit extends Model
{
    protected function casts(): array
    {
        return [
            'amount_ngn' => 'decimal:2',
            'fee_ngn' => 'decimal:2',
            'net_amount_ngn' => 'decimal:2',
            'rate_applied' => 'decimal:4',
            'amount_usd' => 'decimal:4',
            'method' => DepositMethod::class,
            'status' => DepositStatus::class,
            'meta' => 'array',
            // decimal:N casts return a STRING, not a float. When the parked
            // overpay/underpay comparison logic (architecture plan §3(c))
            // lands, it must cast to float or use bccomp() before any
            // arithmetic on these, a naive numeric comparison against the
            // raw string could silently mis-credit.
            'pay_amount' => 'decimal:8',
            'actually_paid' => 'decimal:8',
            'expiration_estimate_date' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The admin who approved/rejected a manual transfer (null until reviewed). */
    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** A manual bank-transfer deposit awaiting/holding an uploaded receipt. */
    public function isManual(): bool
    {
        return $this->method === DepositMethod::ManualTransfer;
    }

    public function hasReceipt(): bool
    {
        return $this->receipt_path !== null && $this->receipt_path !== '';
    }

    /** @return MorphMany<Transaction, $this> */
    public function transactions(): MorphMany
    {
        return $this->morphMany(Transaction::class, 'reference');
    }
}
