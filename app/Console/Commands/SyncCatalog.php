<?php

namespace App\Console\Commands;

use App\Enums\Provider;
use App\Models\Setting;
use App\Services\CatalogMapper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * Orchestrates one on-demand catalogue sync so it can run DETACHED from the web
 * request. The admin "Sync now" button spawns this in the background (the
 * larger providers take minutes to pull and upsert, far longer than the
 * web/proxy timeout, so a synchronous run 504s). It runs providers:sync, maps
 * new rows into the canonical layer, and records a status line the admin panel
 * reads back from the `catalog_sync_status` setting.
 */
class SyncCatalog extends Command
{
    protected $signature = 'catalog:sync {provider : Provider key (smspool, getatext, daisy, or hero)}';

    protected $description = 'Sync one provider catalogue then canonical-map, recording status for the admin panel';

    public function handle(CatalogMapper $mapper): int
    {
        $key = (string) $this->argument('provider');
        $label = Provider::adminName($key);

        $this->writeStatus('running', "Syncing {$label}...");

        $exit = Artisan::call('providers:sync', ['provider' => $key]);
        $output = trim(Artisan::output());

        if ($exit !== 0) {
            $this->writeStatus('failed', "{$label}: {$output}");
            $this->error($output);

            return self::FAILURE;
        }

        $map = $mapper->mapAll(relink: false);
        $summary = trim("{$output} Canonical: {$map['canonicals_created']} created, {$map['services_linked']} linked.");

        $this->writeStatus('done', "{$label}: {$summary}");
        $this->info($summary);

        return self::SUCCESS;
    }

    private function writeStatus(string $state, string $message): void
    {
        Setting::set('catalog_sync_status', json_encode([
            'state' => $state,
            'message' => $message,
            'at' => now()->toISOString(),
        ]));
    }
}
