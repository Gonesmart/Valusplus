<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wholesale reselling: import a wholesaler's catalogue into the existing
 * marketplace as products owned by a reserved system "supply vendor", so the
 * storefront, buyer-protection, credential reveal, disputes and refunds all
 * work unchanged. Deny-by-default: nothing is imported or shown until an admin
 * allowlists a category, selects a product, sets a markup and activates it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table) {
            // 'manual' (a real vendor listed it) | 'wholesale' (imported from an API).
            $table->string('source', 16)->default('manual')->after('vendor_id');
            $table->string('external_provider', 32)->nullable()->after('source');
            $table->string('external_id', 64)->nullable()->after('external_provider');
            // What we pay the wholesaler (NGN). price_ngn stays the customer price.
            $table->decimal('cost_ngn', 12, 2)->nullable()->after('price_ngn');
            $table->boolean('external_in_stock')->default(true)->after('cost_ngn');
            $table->unsignedInteger('external_stock_count')->nullable()->after('external_in_stock');
            $table->timestamp('external_synced_at')->nullable()->after('external_stock_count');
            $table->index(['external_provider', 'external_id']);
        });

        Schema::table('marketplace_inventory', function (Blueprint $table) {
            // The wholesaler returns a single delimited credential string whose
            // shape varies by category; stored verbatim, encrypted, shown as a
            // copyable block on reveal. Manual items keep the structured columns.
            $table->text('credentials_blob')->nullable()->after('auth_key');
        });

        Schema::table('marketplace_orders', function (Blueprint $table) {
            $table->string('external_provider', 32)->nullable()->after('inventory_id');
            $table->string('external_order_id', 64)->nullable()->after('external_provider');
            // The wholesaler charged us but we couldn't confirm delivery (lost
            // response). The buyer is refunded; an admin reconciles the paid item.
            $table->boolean('provider_uncertain')->default(false)->after('external_order_id');
        });

        // Staging: the wholesaler's categories, with the admin allowlist toggle.
        Schema::create('wholesale_categories', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32);
            $table->string('external_id', 64);
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('icon_url', 2048)->nullable();
            $table->text('description')->nullable();
            // Deny-by-default: a category's products are eligible only once allowed.
            $table->boolean('is_allowed')->default(false);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'external_id']);
        });

        // Staging: the wholesaler's products + import/exclude state and the link
        // to the live marketplace product once imported.
        Schema::create('wholesale_products', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32);
            $table->string('external_id', 64);
            $table->string('category_external_id', 64)->nullable();
            $table->string('name');
            $table->decimal('cost_ngn', 12, 2)->default(0);
            $table->unsignedInteger('stock_count')->default(0);
            $table->boolean('in_stock')->default(false);
            $table->unsignedInteger('min_order')->default(1);
            $table->unsignedInteger('max_order')->nullable();
            $table->boolean('is_imported')->default(false);
            // Explicit block: an excluded product never re-appears on re-sync.
            $table->boolean('is_excluded')->default(false);
            $table->foreignId('product_id')->nullable()->constrained('marketplace_products')->nullOnDelete();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'external_id']);
            $table->index(['provider', 'category_external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wholesale_products');
        Schema::dropIfExists('wholesale_categories');

        Schema::table('marketplace_orders', function (Blueprint $table) {
            $table->dropColumn(['external_provider', 'external_order_id', 'provider_uncertain']);
        });
        Schema::table('marketplace_inventory', function (Blueprint $table) {
            $table->dropColumn('credentials_blob');
        });
        Schema::table('marketplace_products', function (Blueprint $table) {
            $table->dropIndex(['external_provider', 'external_id']);
            $table->dropColumn(['source', 'external_provider', 'external_id', 'cost_ngn', 'external_in_stock', 'external_stock_count', 'external_synced_at']);
        });
    }
};
