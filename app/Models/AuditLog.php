<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per sensitive admin action. Stores who/what/which-subject/when only —
 * NEVER the secret value that changed (that would defeat encrypting it at rest).
 */
#[Fillable(['user_id', 'action', 'subject'])]
class AuditLog extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(?User $actor, string $action, ?string $subject = null): self
    {
        return static::create([
            'user_id' => $actor?->id,
            'action' => $action,
            'subject' => $subject,
        ]);
    }
}
