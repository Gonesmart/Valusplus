<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Provider;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\ProviderPerformance;
use App\Support\ProviderFailureLog;
use App\Support\ProviderPause;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin view of each provider's recent code-delivery quality. Real supplier
 * names are shown (this is admin-only). The snapshot auto-refreshes when it's
 * older than the configured window; "Recalculate now" forces it.
 */
class ProviderPerformanceController extends Controller
{
    public function __construct(private readonly ProviderPerformance $performance) {}

    public function index(): View
    {
        // Auto-update: recompute if the snapshot is older than refresh_hours.
        $this->performance->refreshIfStale();

        $stats = $this->performance->stats();
        $backupConfig = (array) config('providers.backup_only', []);

        // One row per known provider (0s when it had no orders in the window).
        $rows = collect(Provider::cases())->map(function (Provider $p) use ($stats, $backupConfig): array {
            $s = $stats[$p->value] ?? [];

            return [
                'key' => $p->value,
                'name' => $p->adminLabel(),
                'judged' => (int) ($s['judged'] ?? 0),
                'completed' => (int) ($s['completed'] ?? 0),
                'expired' => (int) ($s['expired'] ?? 0),
                'late_cancels' => (int) ($s['late_cancels'] ?? 0),
                'refunded' => (int) ($s['refunded'] ?? 0),
                'success_rate' => $s['success_rate'] ?? null,
                'deprioritized' => (bool) ($s['deprioritized'] ?? false),
                'backup_countries' => (array) ($backupConfig[$p->value] ?? []),
                'paused' => ProviderPause::isPaused($p->value),
            ];
        });

        // Recent fulfilment failures (why a purchase said "temporarily
        // unavailable"), resolved to real supplier names for this admin view.
        $failures = collect(ProviderFailureLog::recent())->map(function (array $f): array {
            return [
                'at' => $f['at'] ?? null,
                'provider' => Provider::adminName($f['provider'] ?? ''),
                'sentinel' => $f['sentinel'] ?? 'ERROR',
                'message' => $f['message'] ?? '',
                'service' => $f['service'] ?? null,
                'country' => $f['country'] ?? null,
            ];
        })->all();

        return view('admin.provider-performance.index', [
            'rows' => $rows,
            'failures' => $failures,
            'computedAt' => $this->performance->computedAt(),
            'windowHours' => (int) config('providers.performance.window_hours', 24),
            'refreshHours' => (int) config('providers.performance.refresh_hours', 48),
            'lateMinutes' => (int) config('providers.performance.late_cancel_minutes', 6),
            'threshold' => (float) config('providers.performance.success_threshold', 0.60),
            'minSample' => (int) config('providers.performance.min_sample', 8),
        ]);
    }

    public function refresh(): RedirectResponse
    {
        $this->performance->refresh();

        return back()->with('status', 'Provider performance recalculated from the last '.config('providers.performance.window_hours', 24).' hours.');
    }

    /** Clear the recent-failures diagnostics log. */
    public function clearFailures(): RedirectResponse
    {
        ProviderFailureLog::clear();

        return back()->with('status', 'Provider failure log cleared.');
    }

    /**
     * Pause or resume one provider. Paused providers are excluded from every
     * new quote/rental (CanonicalCatalog); in-flight orders keep polling. The
     * others are unaffected.
     */
    public function togglePause(Request $request, string $provider): RedirectResponse
    {
        abort_unless(Provider::tryFrom($provider) !== null, 404);

        $name = Provider::adminName($provider);

        if (ProviderPause::isPaused($provider)) {
            ProviderPause::resume($provider);
            AuditLog::record($request->user(), 'provider.resumed', $name);

            return back()->with('status', "{$name} resumed, it can take new rentals again.");
        }

        ProviderPause::pause($provider);
        AuditLog::record($request->user(), 'provider.paused', $name);

        return back()->with('status', "{$name} paused, no new rentals will be routed to it. In-flight orders keep polling.");
    }
}
