<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links each per-provider service row to its canonical service. Nullable: an
 * unmapped provider row simply doesn't appear in the unified storefront yet.
 * nullOnDelete so removing a canonical service unlinks its provider rows
 * rather than deleting them (the provider rows and their pricing stay intact).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->foreignId('canonical_service_id')
                ->nullable()
                ->after('name')
                ->constrained('canonical_services')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('canonical_service_id');
        });
    }
};
