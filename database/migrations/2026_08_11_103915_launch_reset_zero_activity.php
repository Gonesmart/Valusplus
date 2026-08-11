<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-off LAUNCH RESET (confirmed by the owner): zero out all demo/test
 * ACTIVITY so every analytics dashboard starts at zero for go-live, while
 * KEEPING all accounts, settings/keys, and catalogue (services, prices, eSIM
 * plans, marketplace categories/products/inventory, vendors).
 *
 * Deletes: SMS orders, wallet transactions, deposits, eSIM orders + delivered
 * eSIM profiles, marketplace orders + payouts + disputes, webhook logs.
 * Resets: every user's wallet balance to 0; any sold/reserved/refunded
 * marketplace inventory back to Available (so a vendor's stock stays sellable,
 * with no dangling link to a now-deleted order). Removes only the single
 * seeded test newsletter subscriber.
 *
 * Runs on empty tables during a fresh migrate (tests / new installs), so it is
 * a harmless no-op there. IRREVERSIBLE: down() cannot restore deleted rows,
 * the pre-launch DB backup is the recovery path.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::withoutForeignKeyConstraints(function () {
            $activityTables = [
                'transactions', 'deposits', 'orders',
                'esim_profiles', 'esim_webhook_events', 'esim_orders',
                'vendor_payouts', 'marketplace_disputes', 'marketplace_orders',
                'webhook_logs',
            ];

            foreach ($activityTables as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }

            // Return any sold/reserved/refunded stock to Available so the
            // vendor's catalogue is intact and re-sellable, with no order link.
            if (Schema::hasTable('marketplace_inventory')) {
                DB::table('marketplace_inventory')
                    ->whereIn('status', ['sold', 'reserved', 'refunded'])
                    ->update([
                        'status' => 'available',
                        'order_id' => null,
                        'reserved_at' => null,
                        'sold_at' => null,
                    ]);
            }

            // Every wallet back to zero.
            DB::table('users')->update(['balance' => 0]);

            // Drop the seeded test newsletter subscriber only (keep real signups).
            if (Schema::hasTable('newsletter_subscribers')) {
                DB::table('newsletter_subscribers')->where('email', 'tester@example.com')->delete();
            }
        });
    }

    public function down(): void
    {
        // Irreversible: deleted activity cannot be reconstructed. Restore from
        // the pre-launch DB backup if this ever needs undoing.
    }
};
