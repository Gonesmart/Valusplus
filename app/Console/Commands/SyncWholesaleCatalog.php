<?php

namespace App\Console\Commands;

use App\Models\MarketplaceProduct;
use App\Models\Setting;
use App\Models\WholesaleCategory;
use App\Models\WholesaleProduct;
use App\Services\Wholesale\WholesaleManager;
use Illuminate\Console\Command;
use Throwable;

/**
 * Pulls a wholesaler's catalogue into staging (wholesale_categories /
 * wholesale_products). READ-ONLY: never a purchase. Admin allowlist/import flags
 * (is_allowed / is_imported / is_excluded / product_id) are PRESERVED across
 * re-syncs; only catalogue data (name, cost, stock) is refreshed. Already-
 * imported products also get their live marketplace cost + stock updated.
 *
 * Writes progress to the `wholesale_sync_status` Setting so the admin panel can
 * read it back (the panel spawns this detached, like the SMS catalog sync).
 */
class SyncWholesaleCatalog extends Command
{
    protected $signature = 'wholesale:sync {provider=classytee} {--all : Pull products for every category, not just allowed ones}';

    protected $description = 'Sync a wholesaler catalogue into staging (read-only, no purchases)';

    public function handle(WholesaleManager $manager): int
    {
        $key = (string) $this->argument('provider');

        if (! $manager->isEnabled($key)) {
            $this->error("Wholesale provider [{$key}] is not enabled.");

            return self::FAILURE;
        }

        $this->setStatus($key, 'running', "Syncing {$manager->label($key)}...");

        try {
            $driver = $manager->driver($key);

            $categories = $driver->getCategories();
            foreach ($categories as $c) {
                WholesaleCategory::updateOrCreate(
                    ['provider' => $key, 'external_id' => $c['external_id']],
                    [
                        'name' => $c['name'],
                        'slug' => $c['slug'],
                        'icon_url' => $c['icon_url'],
                        'description' => $c['description'],
                        'synced_at' => now(),
                    ],
                );
            }

            // Products carry no category id in the list response, so fetch per
            // category to attribute them. Pull allowed categories only, unless
            // --all (so the admin can browse everything before allowing).
            $allowedIds = WholesaleCategory::where('provider', $key)
                ->when(! $this->option('all'), fn ($q) => $q->where('is_allowed', true))
                ->pluck('external_id');

            $productCount = 0;
            foreach ($allowedIds as $categoryId) {
                $categoryIcon = WholesaleCategory::where('provider', $key)->where('external_id', $categoryId)->value('icon_url');

                foreach ($driver->getProducts($categoryId) as $p) {
                    $staged = WholesaleProduct::updateOrCreate(
                        ['provider' => $key, 'external_id' => $p['external_id']],
                        [
                            'category_external_id' => $categoryId,
                            'name' => $p['name'],
                            'cost_ngn' => $p['cost_ngn'],
                            'stock_count' => $p['stock_count'],
                            'in_stock' => $p['in_stock'],
                            'min_order' => $p['min_order'],
                            'max_order' => $p['max_order'],
                            'synced_at' => now(),
                        ],
                    );

                    // Keep the live imported product's stock/cost fresh, and
                    // backfill its image from the category icon when it has none.
                    if ($staged->is_imported && $staged->product_id) {
                        $update = [
                            'cost_ngn' => $p['cost_ngn'],
                            'external_in_stock' => $p['in_stock'],
                            'external_stock_count' => $p['stock_count'],
                            'external_synced_at' => now(),
                        ];
                        $live = MarketplaceProduct::withTrashed()->find($staged->product_id);
                        if ($live && ! $live->image_path && ! $live->external_image_url && $categoryIcon) {
                            $update['external_image_url'] = $categoryIcon;
                        }
                        MarketplaceProduct::withTrashed()->where('id', $staged->product_id)->update($update);
                    }

                    $productCount++;
                }
            }

            $this->setStatus($key, 'success', "Synced {$categories->count()} categories, {$productCount} products.");
            $this->info("Done: {$categories->count()} categories, {$productCount} products.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->setStatus($key, 'error', 'Sync failed: '.$e->getMessage());
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function setStatus(string $provider, string $state, string $message): void
    {
        Setting::set('wholesale_sync_status', json_encode([
            'provider' => $provider,
            'state' => $state,
            'message' => $message,
            'at' => now()->toISOString(),
        ]));
    }
}
