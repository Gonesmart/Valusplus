<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A marketplace purchase (MASTER §12-13). The buyer pays from their USD wallet
 * (amount_usd), while the marketplace figures are NGN-canonical (amount_ngn,
 * commission, vendor net) to match the tier thresholds. A wallet purchase
 * delivers instantly and lands in Held: the buyer has the account, the vendor's
 * earning is held through the buyer-protection window (released in Phase 2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors');
            $table->foreignId('product_id')->constrained('marketplace_products');
            $table->foreignId('inventory_id')->nullable()->constrained('marketplace_inventory')->nullOnDelete();

            $table->decimal('amount_ngn', 12, 2);       // price charged (NGN)
            $table->decimal('amount_usd', 12, 4);       // actual wallet debit (USD)
            $table->decimal('commission_ngn', 12, 2)->default(0);
            $table->decimal('vendor_net_ngn', 12, 2)->default(0);

            $table->string('status', 16)->default('held'); // MarketOrderStatus
            $table->timestamp('protection_until')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->boolean('refund_processed')->default(false);
            $table->timestamps();

            $table->index(['buyer_id', 'status']);
            $table->index(['vendor_id', 'status']);
            $table->index(['status', 'protection_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_orders');
    }
};
