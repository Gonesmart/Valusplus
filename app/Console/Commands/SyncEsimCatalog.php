<?php

namespace App\Console\Commands;

use App\Enums\EsimProvider;
use App\Models\EsimPlan;
use App\Models\Setting;
use App\Services\Esim\EsimPricing;
use App\Services\Esim\EsimProviderManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pulls one eSIM provider's catalogue and upserts it into esim_plans. Mirrors
 * providers:sync on the SMS side: READ-ONLY (never a purchase), resolved via
 * realDriver() so it stays decoupled from ESIM_FAKE, and new plans land
 * is_active=false for admin review + markup. provider_cost is refreshed on
 * every sync; customer_price is recomputed from the plan's own markup (or the
 * global default). It records a status line the admin panel reads back, so the
 * same command serves both a direct run and a detached background "Sync now".
 */
class SyncEsimCatalog extends Command
{
    protected $signature = 'esim:sync {provider : eSIM provider key (esim_access or esim_go)}';

    protected $description = "Pull an eSIM provider's plan catalogue and upsert it into esim_plans";

    public function handle(EsimProviderManager $providers, EsimPricing $pricing): int
    {
        $key = (string) $this->argument('provider');
        $label = EsimProvider::adminName($key);

        $this->writeStatus('running', "Syncing {$label}...");
        Log::info('esim.sync.start', ['provider' => $key]);

        $driver = $providers->realDriver($key);

        if ($driver === null) {
            $this->writeStatus('failed', "{$label}: no adapter configured.");
            $this->error("eSIM provider [{$key}] is not configured.");

            return self::FAILURE;
        }

        try {
            $rows = $driver->syncPlans();
        } catch (Throwable $e) {
            report($e);
            $this->writeStatus('failed', "{$label}: {$e->getMessage()}");
            $this->error("[{$key}] sync failed: {$e->getMessage()}");

            return self::FAILURE;
        }

        $new = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            // One malformed row (e.g. a provider field that overflows a column)
            // must never abort the whole catalogue: log it, skip it, carry on.
            try {
                $plan = EsimPlan::query()->firstOrNew([
                    'provider' => $key,
                    'provider_plan_code' => $row['provider_plan_code'],
                ]);
                $isNew = ! $plan->exists;

                $plan->fill([
                    'slug' => $row['slug'],
                    'name' => $row['name'],
                    'description' => $row['description'],
                    'country_code' => $row['country_code'],
                    'country_name' => $row['country_name'],
                    'region' => $row['region'],
                    'data_amount_bytes' => $row['data_amount_bytes'],
                    'unlimited' => $row['unlimited'],
                    'duration_days' => $row['duration_days'],
                    'speed' => $row['speed'],
                    'provider_cost' => $row['provider_cost'],
                    'currency' => $row['currency'],
                    'supports_topup' => $row['supports_topup'],
                    'raw' => $row['raw'],
                    'last_synced_at' => now(),
                ]);

                // New plans stay inactive until an admin reviews them; existing
                // plans keep their is_active + markup as set by the admin.
                if ($isNew) {
                    $plan->is_active = false;
                }

                $plan->save();

                // Recompute the sell price from the (possibly refreshed) cost.
                $pricing->reprice($plan);

                if ($isNew) {
                    $new++;
                }
            } catch (Throwable $e) {
                report($e);
                Log::warning('esim.sync.row_skipped', [
                    'provider' => $key,
                    'code' => $row['provider_plan_code'] ?? null,
                    'message' => $e->getMessage(),
                ]);
                $skipped++;
            }
        }

        $skippedNote = $skipped > 0 ? " {$skipped} skipped (see logs)." : '';
        $summary = "Synced {$rows->count()} plan(s) for [{$key}], {$new} new (inactive until reviewed).{$skippedNote}";
        $this->writeStatus('done', "{$label}: {$summary}");
        $this->info($summary);

        return self::SUCCESS;
    }

    private function writeStatus(string $state, string $message): void
    {
        Setting::set('esim_sync_status', json_encode([
            'state' => $state,
            'message' => $message,
            'at' => now()->toISOString(),
        ]));
    }
}
