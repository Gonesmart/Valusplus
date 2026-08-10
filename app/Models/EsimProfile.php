<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Installation data + usage for a provisioned eSIM. The activation fields are
 * cast 'encrypted' so they are ciphertext at rest and only decrypt in-process
 * for the owning customer (authorization is enforced in the controller, never
 * here). ICCID stays plaintext, it is an identifier, not a credential.
 */
#[Fillable([
    'esim_order_id', 'user_id', 'provider', 'iccid', 'imsi', 'eid',
    'activation_code', 'qr_code_url', 'smdp_address', 'apn', 'status',
    'data_amount_bytes', 'data_used_bytes', 'expires_at', 'usage_synced_at',
])]
class EsimProfile extends Model
{
    protected function casts(): array
    {
        return [
            'eid' => 'encrypted',
            'activation_code' => 'encrypted',
            'qr_code_url' => 'encrypted',
            'smdp_address' => 'encrypted',
            'apn' => 'encrypted',
            'data_amount_bytes' => 'integer',
            'data_used_bytes' => 'integer',
            'expires_at' => 'datetime',
            'usage_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<EsimOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(EsimOrder::class, 'esim_order_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Bytes remaining, or null when the allowance is unknown/unlimited.
     */
    public function remainingBytes(): ?int
    {
        if ($this->data_amount_bytes === null) {
            return null;
        }

        return max(0, (int) $this->data_amount_bytes - (int) $this->data_used_bytes);
    }

    public function usedPercent(): ?int
    {
        $total = (int) $this->data_amount_bytes;

        if ($total <= 0) {
            return null;
        }

        return (int) min(100, round(((int) $this->data_used_bytes / $total) * 100));
    }
}
