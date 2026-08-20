<?php

namespace App\Console\Commands;

use App\Services\ProviderPerformance;
use Illuminate\Console\Command;

/**
 * Recomputes the per-provider code-delivery snapshot from the last window's
 * orders. Read-only against the DB (no money, no provider API). Intended to run
 * roughly every refresh_hours; since the host has no cron, it's also refreshed
 * lazily on admin page loads, this command is the manual/scheduled equivalent.
 */
class ComputeProviderPerformance extends Command
{
    protected $signature = 'providers:performance';

    protected $description = 'Recalculate provider success/cancel rates from recent orders';

    public function handle(ProviderPerformance $performance): int
    {
        $stats = $performance->refresh();

        foreach ($stats as $provider => $s) {
            $rate = $s['success_rate'] === null ? 'n/a' : number_format($s['success_rate'] * 100, 1).'%';
            $this->line(sprintf(
                '%-10s judged=%-4d completed=%-4d late-cancels=%-4d success=%-6s %s',
                $provider, $s['judged'], $s['completed'], $s['late_cancels'], $rate,
                $s['deprioritized'] ? 'DEPRIORITISED' : '',
            ));
        }

        $this->info('Provider performance snapshot updated.');

        return self::SUCCESS;
    }
}
