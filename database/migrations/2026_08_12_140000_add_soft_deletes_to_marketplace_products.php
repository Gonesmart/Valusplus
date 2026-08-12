<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soft-delete marketplace products. A product that has past orders can't be
 * hard-deleted (the orders FK references it, and its sold inventory holds
 * credentials the buyer already paid for). Soft-deleting removes it from the
 * vendor's list and the storefront while keeping the row so buyer purchase
 * history and sold credentials survive. See Vendor/Admin ProductController.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
