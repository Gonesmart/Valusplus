<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'provider', 'provider_plan_code', 'slug', 'name', 'description',
    'country_code', 'country_name', 'region', 'data_amount_bytes', 'unlimited',
    'duration_days', 'speed', 'provider_cost', 'currency', 'markup_type',
    'markup_value', 'customer_price', 'supports_topup', 'is_active',
    'last_synced_at', 'raw',
])]
class EsimPlan extends Model
{
    protected function casts(): array
    {
        return [
            'data_amount_bytes' => 'integer',
            'unlimited' => 'boolean',
            'duration_days' => 'integer',
            'provider_cost' => 'decimal:4',
            'markup_value' => 'decimal:2',
            'customer_price' => 'decimal:4',
            'supports_topup' => 'boolean',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
            'raw' => 'array',
        ];
    }

    /** @return HasMany<EsimOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(EsimOrder::class);
    }

    /** @param  Builder<EsimPlan>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Human-friendly data allowance, e.g. "5 GB" or "Unlimited". Bytes in,
     * powers-of-1000 out (how carriers quote data).
     */
    public function dataLabel(): string
    {
        if ($this->unlimited) {
            return 'Unlimited';
        }

        $bytes = (int) $this->data_amount_bytes;

        if ($bytes <= 0) {
            return '—';
        }

        $gb = $bytes / 1_000_000_000;

        return $gb >= 1
            ? rtrim(rtrim(number_format($gb, 2), '0'), '.').' GB'
            : round($bytes / 1_000_000).' MB';
    }

    public function durationLabel(): string
    {
        $days = (int) $this->duration_days;

        return $days > 0 ? $days.' '.($days === 1 ? 'day' : 'days') : '—';
    }

    /**
     * Storefront title. A regional plan's country_name is a raw list of country
     * codes ("NO,DE,BE,FI,...") which is unreadable and overflows, so it becomes
     * a clean region label like "Europe 35+ areas". A single-country plan keeps
     * its normalised country name ("United States").
     */
    public function displayName(): string
    {
        $name = trim((string) $this->country_name);

        if ($name === '') {
            return trim((string) ($this->region ?: $this->name)) ?: 'eSIM';
        }

        $codes = array_values(array_filter(
            array_map('trim', preg_split('/[,\/|]+/', $name) ?: []),
            fn ($c) => $c !== ''
        ));

        // Two or more codes => a regional / multi-country plan.
        if (count($codes) >= 2) {
            $region = trim((string) $this->region);
            if ($region === '') {
                $region = trim(\Illuminate\Support\Str::before((string) $this->name, '('));
            }
            $region = $region !== '' ? $region : 'Multi-country';

            $count = $this->areaCount() ?? count($codes);

            return "{$region} {$count}+ areas";
        }

        // Single country. If the name is really a bare ISO code ("TR"), resolve it
        // to a proper country name ("Turkey"); otherwise normalise the name.
        $single = $codes[0] ?? $name;
        if (preg_match('/^[A-Za-z]{2}$/', $single) && ($resolved = \App\Support\CountryFlag::name($single)) !== null) {
            return $resolved;
        }

        return \App\Support\CountryNormalizer::canonical($this->country_name, $this->country_code);
    }

    /** Area count parsed from a plan name like "Europe (35 areas) ...", if present. */
    private function areaCount(): ?int
    {
        if (preg_match('/\((\d+)\+?\s*areas?\)/i', (string) $this->name, $m)) {
            return (int) $m[1];
        }

        return null;
    }
}
