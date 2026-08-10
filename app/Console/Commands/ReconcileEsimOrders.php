<?php

namespace App\Console\Commands;

use App\Enums\EsimOrderStatus;
use App\Models\EsimOrder;
use App\Services\Esim\EsimOrderService;
use Illuminate\Console\Command;

/**
 * Advances eSIM orders stuck in Provisioning: polls the provider for each and
 * either completes it (profile allocated) or, past the provisioning timeout,
 * fails + refunds it. This is the browser-independent safety net for eSIM
 * Access's async allocation (webhooks are the fast path; this catches anything
 * a missed/failed webhook left behind). No cron on shared hosting, so it is run
 * detached via exec, same as the SMS catalogue sync.
 */
class ReconcileEsimOrders extends Command
{
    protected $signature = 'esim:reconcile {--limit=100 : Max provisioning orders to check this run}';

    protected $description = 'Poll provisioning eSIM orders and complete or time-out + refund them';

    public function handle(EsimOrderService $orders): int
    {
        $pending = EsimOrder::query()
            ->where('status', EsimOrderStatus::Provisioning)
            ->orderBy('created_at')
            ->limit((int) $this->option('limit'))
            ->get();

        $completed = 0;
        $refunded = 0;

        foreach ($pending as $order) {
            $result = $orders->checkOrderStatus($order);

            match ($result->status) {
                EsimOrderStatus::Completed => $completed++,
                EsimOrderStatus::Failed, EsimOrderStatus::Refunded => $refunded++,
                default => null,
            };
        }

        $this->info("Reconciled {$pending->count()} order(s): {$completed} completed, {$refunded} failed/refunded.");

        return self::SUCCESS;
    }
}
