<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A stored result for one client Idempotency-Key on a money-moving API call.
 * order_id null = reserved/in-progress; filled = complete, replay the stored
 * response verbatim instead of charging again.
 */
class IdempotencyKey extends Model
{
    protected $fillable = ['user_id', 'key', 'operation', 'order_id', 'response_code', 'response'];

    protected function casts(): array
    {
        return [
            'response' => 'array',
        ];
    }
}
