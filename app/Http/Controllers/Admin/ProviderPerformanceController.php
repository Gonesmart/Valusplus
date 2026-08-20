<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Provider;
use App\Http\Controllers\Controller;
use App\Services\ProviderPerformance;
use Illuminate\Http\RedirectResponse;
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
                'name' => $p->adminLabel(),
                'judged' => (int) ($s['judged'] ?? 0),
                'completed' => (int) ($s['completed'] ?? 0),
                'expired' => (int) ($s['expired'] ?? 0),
                'late_cancels' => (int) ($s['late_cancels'] ?? 0),
                'refunded' => (int) ($s['refunded'] ?? 0),
                'success_rate' => $s['success_rate'] ?? null,
                'deprioritized' => (bool) ($s['deprioritized'] ?? false),
                'backup_countries' => (array) ($backupConfig[$p->value] ?? []),
            ];
        });

        return view('admin.provider-performance.index', [
            'rows' => $rows,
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
}
