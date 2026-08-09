<?php

namespace App\Console\Commands;

use App\Services\CatalogMapper;
use Illuminate\Console\Command;

/**
 * Groups per-provider service rows into canonical services by normalized name
 * (the unified-catalogue layer). Read-through-safe: it only writes
 * canonical_services rows and services.canonical_service_id, never touches
 * pricing, orders, or any provider API. Idempotent, re-running only fills
 * newly-synced, still-unmapped rows unless --relink is passed.
 */
class MapCatalog extends Command
{
    protected $signature = 'catalog:map {--relink : Overwrite existing canonical links, not just fill unmapped rows}';

    protected $description = 'Group per-provider service rows into canonical services by normalized name';

    public function handle(CatalogMapper $mapper): int
    {
        $relink = (bool) $this->option('relink');

        $result = $mapper->mapAll($relink);

        $this->info(sprintf(
            'Mapped catalogue: %d canonical service(s) created, %d provider service(s) linked%s',
            $result['canonicals_created'],
            $result['services_linked'],
            $relink ? ' (relink mode).' : '.',
        ));

        return self::SUCCESS;
    }
}
