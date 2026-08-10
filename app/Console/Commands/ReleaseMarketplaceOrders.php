<?php

namespace App\Console\Commands;

use App\Services\Marketplace\MarketplaceReleaseService;
use Illuminate\Console\Command;

/**
 * Clears the buyer-protection hold on delivered marketplace orders (MASTER
 * §13). Any Held order whose protection window has elapsed, with no active
 * dispute, is Released: the vendor's earning moves from pending to available
 * and the sale counts toward their tier.
 *
 * Runs browser-independently so a release never waits on a page being open.
 * It is hung off the scheduler (see routes/console.php), and is safe to run
 * repeatedly, every release is row-locked and idempotent.
 */
class ReleaseMarketplaceOrders extends Command
{
    protected $signature = 'marketplace:release {--limit=200 : Max held orders to release this run}';

    protected $description = 'Release marketplace orders whose buyer-protection window has elapsed';

    public function handle(MarketplaceReleaseService $releaser): int
    {
        if (! config('marketplace.feature_enabled')) {
            $this->info('Marketplace is disabled; nothing to release.');

            return self::SUCCESS;
        }

        $released = $releaser->releaseDue((int) $this->option('limit'));

        $this->info("Released {$released} marketplace order(s).");

        return self::SUCCESS;
    }
}
