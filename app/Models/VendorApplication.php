<?php

namespace App\Models;

use App\Enums\VendorApplicationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'display_name', 'product_type', 'description', 'links', 'extra',
    'status', 'rights_attested', 'admin_notes', 'reviewed_by', 'reviewed_at',
])]
class VendorApplication extends Model
{
    protected function casts(): array
    {
        return [
            'status' => VendorApplicationStatus::class,
            'rights_attested' => 'boolean',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === VendorApplicationStatus::Pending;
    }
}
