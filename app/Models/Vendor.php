<?php

namespace App\Models;

use App\Enums\MarketOrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'display_name', 'bio', 'payout_details', 'status', 'tier',
    'qualifying_sales_ngn', 'approved_by', 'approved_at',
])]
class Vendor extends Model
{
    protected function casts(): array
    {
        return [
            'status' => VendorStatus::class,
            'tier' => VendorTier::class,
            'qualifying_sales_ngn' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<MarketplaceProduct, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(MarketplaceProduct::class);
    }

    /** @return HasMany<MarketplaceOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(MarketplaceOrder::class);
    }

    /** @return HasMany<VendorPayout, $this> */
    public function payouts(): HasMany
    {
        return $this->hasMany(VendorPayout::class);
    }

    /** @return HasMany<MarketplaceDispute, $this> */
    public function disputes(): HasMany
    {
        return $this->hasMany(MarketplaceDispute::class);
    }

    public function isActive(): bool
    {
        return $this->status === VendorStatus::Active;
    }

    // --- Earnings (MASTER §16) ---------------------------------------------
    // All figures are DERIVED from orders + payouts, never a running column
    // that could drift. `qualifying_sales_ngn` is the only cached number, and
    // it is recomputed from released orders inside the release transaction.

    /** Earnings still in the buyer-protection hold or frozen by a dispute. */
    public function pendingEarningsNgn(): float
    {
        return (float) $this->orders()
            ->whereIn('status', [MarketOrderStatus::Held->value, MarketOrderStatus::Disputed->value])
            ->sum('vendor_net_ngn');
    }

    /** Lifetime earnings that have cleared the protection window. */
    public function releasedEarningsNgn(): float
    {
        return (float) $this->orders()
            ->where('status', MarketOrderStatus::Released->value)
            ->sum('vendor_net_ngn');
    }

    /** Amount tied up in payout requests not yet paid out (or paid). */
    private function withdrawnNgn(): float
    {
        return (float) $this->payouts()
            ->whereIn('status', [PayoutStatus::Requested->value, PayoutStatus::Paid->value])
            ->sum('amount_ngn');
    }

    /** Released earnings not yet requested or paid out, the withdrawable balance. */
    public function availableEarningsNgn(): float
    {
        return round($this->releasedEarningsNgn() - $this->withdrawnNgn(), 2);
    }

    // --- Tier progress (MASTER §14-15) -------------------------------------

    public function nextTier(): ?VendorTier
    {
        return $this->tier->next();
    }

    /** Remaining qualifying (released) sales needed to reach the next tier. */
    public function amountToNextTierNgn(): float
    {
        $next = $this->nextTier();

        return $next === null
            ? 0.0
            : max(0.0, round($next->thresholdNgn() - (float) $this->qualifying_sales_ngn, 2));
    }

    /** Progress toward the next tier as a 0-100 percentage (0 at top tier). */
    public function tierProgressPercent(): float
    {
        $next = $this->nextTier();

        if ($next === null || $next->thresholdNgn() <= 0) {
            return 100.0;
        }

        return round(min(100.0, (float) $this->qualifying_sales_ngn / $next->thresholdNgn() * 100), 1);
    }
}
