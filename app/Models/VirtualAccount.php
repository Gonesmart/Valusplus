<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Schema-only per CLAUDE.md decision 7 — not wired into any deposit flow yet.
 */
#[Fillable(['user_id', 'account_number', 'account_name', 'bank_name', 'bank_code', 'alias', 'provider'])]
class VirtualAccount extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
