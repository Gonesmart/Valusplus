<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A single, admin-managed announcement (singleton row, id=1). Ships with no
 * row at all, {@see current()} lazily creates an empty/inactive one so
 * nothing customer-facing renders until an admin explicitly writes content.
 */
#[Fillable(['body', 'button_1_label', 'button_1_url', 'button_2_label', 'button_2_url', 'is_active', 'require_consent', 'consent_text'])]
class Announcement extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'require_consent' => 'boolean',
            'version' => 'integer',
        ];
    }

    /** The checkbox label shown when consent is required (falls back to a default). */
    public function consentLabel(): string
    {
        return filled($this->consent_text)
            ? $this->consent_text
            : 'I have read and understood this announcement.';
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate(['id' => 1], ['is_active' => false, 'version' => 1]);
    }

    public function shouldDisplay(): bool
    {
        return $this->is_active && filled($this->body);
    }
}
