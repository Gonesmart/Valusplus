<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A provider-agnostic service the customer sees once (e.g. "WhatsApp"),
 * regardless of how many upstream providers actually offer it. Per-provider
 * `services` rows point here via canonical_service_id; the order engine reads
 * this grouping to pick the cheapest in-stock provider at purchase time.
 */
#[Fillable(['name', 'slug', 'category', 'is_active'])]
class CanonicalService extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * The stable grouping key for a service name: lowercased, stripped to
     * alphanumerics, so "WhatsApp", "Whats App", and "whatsapp" all collapse
     * to the same "whatsapp". This is what the auto-mapper dedupes on, so two
     * providers naming the same service slightly differently still group.
     */
    public static function slugFor(string $name): string
    {
        return Str::of($name)->lower()->replaceMatches('/[^a-z0-9]+/', '')->value();
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }
}
