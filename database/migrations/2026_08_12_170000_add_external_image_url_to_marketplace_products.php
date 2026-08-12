<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A remote image URL for products that have no uploaded image_path, currently
 * wholesale imports, which take the wholesaler's category icon so they aren't
 * blank in the storefront.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table) {
            $table->string('external_image_url', 2048)->nullable()->after('image_path');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_products', function (Blueprint $table) {
            $table->dropColumn('external_image_url');
        });
    }
};
