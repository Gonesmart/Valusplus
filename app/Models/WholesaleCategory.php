<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A wholesaler category in staging. Deny-by-default: a category's products are
 * only eligible for import once an admin sets is_allowed. Never shown to
 * customers, this is admin-only import bookkeeping.
 */
#[Fillable([
    'provider', 'external_id', 'name', 'slug', 'icon_url', 'description',
    'is_allowed', 'synced_at',
])]
class WholesaleCategory extends Model
{
    protected function casts(): array
    {
        return [
            'is_allowed' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }
}
