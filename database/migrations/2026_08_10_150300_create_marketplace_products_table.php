<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A vendor's product listing (MASTER §7). Price is NGN (the marketplace is
 * Naira-denominated, matching the commission tiers); a buyer's USD wallet is
 * debited by converting at purchase time. A product holds many individual
 * account inventory records. Only Active products with available inventory are
 * sellable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('marketplace_categories');
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description');
            $table->decimal('price_ngn', 12, 2);
            $table->string('image_path')->nullable();
            // Optional public preview link (validated/sanitised). NEVER a
            // credential, just a marketing/sample URL shown before purchase.
            $table->string('preview_link')->nullable();
            $table->string('status', 16)->default('draft'); // ProductStatus
            $table->string('delivery_type', 16)->default('instant');
            $table->text('terms')->nullable();
            $table->timestamps();

            $table->index(['status', 'category_id']);
            $table->index('vendor_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_products');
    }
};
