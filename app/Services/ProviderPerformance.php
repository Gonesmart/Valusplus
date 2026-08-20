<?php

namespace App\Services;

use App\DataTransferObjects\CanonicalOffer;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Setting;
use App\Support\CountryNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Scores each provider's recent code-delivery quality and decides which
 * providers should be treated as "backup" (tried last, regardless of price).
 *
 * Two rules feed the routing decision (see config/providers.php):
 *  - STATIC: a provider listed in `backup_only` for a country is always backup
 *    there (Hero for the US, whose US delivery is poor).
 *  - DYNAMIC: a provider whose success rate over the last `window_hours` falls
 *    below `success_threshold` (with enough sample) is deprioritised across
 *    every country. "Failure" = expired, provider-refunded, or a customer
 *    cancel AFTER `late_cancel_minutes` (a late cancel means the code never
 *    came, so the customer gave up). Early cancels (a quick change of mind)
 *    don't count against delivery quality.
 *
 * The snapshot is cached in Settings and recomputed at most every
 * `refresh_hours`, there is no cron on the host, so refreshIfStale() is called
 * from admin page loads; the buy path only ever READS the cached snapshot
 * (never recomputes) so a purchase is never slowed by this.
 *
 * Currency/time discipline: only JSON-serialisable scalars and ISO strings are
 * cached, never Carbon/objects (which deserialize as __PHP_Incomplete_Class in
 * production and fatal).
 */
class ProviderPerformance
{
    private const SNAPSHOT_KEY = 'provider_performance';

    private const COMPUTED_AT_KEY = 'provider_performance_computed_at';

    /** Per-provider stats snapshot; recomputes first if stale. */
    public function stats(): array
    {
        $this->refreshIfStale();

        return $this->cachedStats();
    }

    /**
     * Provider keys the dynamic rule currently deprioritises. Read-only: never
     * triggers a recompute, so the buy waterfall stays fast.
     *
     * @return array<int, string>
     */
    public function deprioritizedProviders(): array
    {
        return collect($this->cachedStats())
            ->filter(fn (array $s): bool => ($s['deprioritized'] ?? false) === true)
            ->keys()
            ->all();
    }

    /** True if $provider should be a last-resort backup for $country. */
    public function isBackup(string $provider, string $country): bool
    {
        $backupCountries = (array) (config('providers.backup_only')[$provider] ?? []);
        if (in_array(CountryNormalizer::canonical($country), $backupCountries, true)) {
            return true;
        }

        return in_array($provider, $this->deprioritizedProviders(), true);
    }

    /**
     * Order offers so PREFERRED providers come first (cheapest cost within),
     * then BACKUP providers last (cheapest within). Both the storefront quote
     * and the buy waterfall use this so the price shown equals the price
     * charged, and a backup provider is only ever reached after every preferred
     * one is out of stock.
     *
     * @param  Collection<int, CanonicalOffer>  $offers
     * @return Collection<int, CanonicalOffer>
     */
    public function orderOffers(Collection $offers, string $country): Collection
    {
        // Resolve the backup inputs ONCE for the whole collection (the buy path
        // and storefront list both call this on many offers).
        $canonicalCountry = CountryNormalizer::canonical($country);
        $backupConfig = (array) config('providers.backup_only', []);
        $deprioritized = $this->deprioritizedProviders();

        $isBackup = fn (string $provider): bool =>
            in_array($canonicalCountry, (array) ($backupConfig[$provider] ?? []), true)
            || in_array($provider, $deprioritized, true);

        return $offers
            ->sort(fn (CanonicalOffer $a, CanonicalOffer $b) => [
                $isBackup($a->provider) ? 1 : 0, $a->cost, $a->servicePricingId,
            ] <=> [
                $isBackup($b->provider) ? 1 : 0, $b->cost, $b->servicePricingId,
            ])
            ->values();
    }

    public function refreshIfStale(): void
    {
        $computedAt = $this->computedAt();
        $refreshHours = (int) config('providers.performance.refresh_hours', 48);

        if ($computedAt === null || $computedAt->addHours($refreshHours)->isPast()) {
            $this->refresh();
        }
    }

    /** Force a recompute from the last window's orders and store the snapshot. */
    public function refresh(): array
    {
        $stats = $this->compute();

        Setting::set(self::SNAPSHOT_KEY, json_encode($stats));
        Setting::set(self::COMPUTED_AT_KEY, now()->toIso8601String());

        return $stats;
    }

    public function computedAt(): ?CarbonImmutable
    {
        $raw = Setting::get(self::COMPUTED_AT_KEY);
        if (! $raw) {
            return null;
        }

        try {
            return CarbonImmutable::parse($raw);
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function cachedStats(): array
    {
        $raw = Setting::get(self::SNAPSHOT_KEY);
        if (! $raw) {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @return array<string, array<string, mixed>> */
    private function compute(): array
    {
        $windowHours = (int) config('providers.performance.window_hours', 24);
        $lateMinutes = (int) config('providers.performance.late_cancel_minutes', 6);
        $minSample = (int) config('providers.performance.min_sample', 8);
        $threshold = (float) config('providers.performance.success_threshold', 0.60);
        $since = now()->subHours($windowHours);

        $orders = Order::query()
            ->where('created_at', '>=', $since)
            ->whereIn('status', [
                OrderStatus::Completed->value,
                OrderStatus::Expired->value,
                OrderStatus::Cancelled->value,
                OrderStatus::Refunded->value,
            ])
            ->get(['provider', 'status', 'created_at', 'cancelled_at']);

        $stats = [];

        foreach ($orders->groupBy('provider') as $provider => $rows) {
            $completed = $expired = $refunded = $lateCancel = $earlyCancel = 0;

            foreach ($rows as $o) {
                switch ($o->status) {
                    case OrderStatus::Completed:
                        $completed++;
                        break;
                    case OrderStatus::Expired:
                        $expired++;
                        break;
                    case OrderStatus::Refunded:
                        $refunded++;
                        break;
                    case OrderStatus::Cancelled:
                        $mins = $o->cancelled_at ? abs($o->created_at->diffInMinutes($o->cancelled_at)) : 0;
                        $mins >= $lateMinutes ? $lateCancel++ : $earlyCancel++;
                        break;
                }
            }

            // Delivery-quality denominator excludes early cancels (a quick
            // change of mind is not a delivery failure).
            $failures = $expired + $refunded + $lateCancel;
            $judged = $completed + $failures;
            $successRate = $judged > 0 ? round($completed / $judged, 4) : null;

            $stats[(string) $provider] = [
                'completed' => $completed,
                'expired' => $expired,
                'refunded' => $refunded,
                'late_cancels' => $lateCancel,
                'early_cancels' => $earlyCancel,
                'judged' => $judged,
                'success_rate' => $successRate,
                'deprioritized' => $judged >= $minSample && $successRate !== null && $successRate < $threshold,
            ];
        }

        return $stats;
    }
}
