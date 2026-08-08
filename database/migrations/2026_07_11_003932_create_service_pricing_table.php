<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('service_pricing', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            // Both USD. cost = what the provider charges us; user_price = cost marked
            // up (global default markup unless markup_value below overrides it).
            $table->decimal('cost', 10, 4);
            $table->decimal('user_price', 10, 4);
            // Per-service/per-country override of the global markup percentage.
            // Schema hook only — unused until a later phase (global default markup
            // in `settings` is what's actually applied at launch).
            $table->decimal('markup_value', 5, 2)->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['service_id', 'country_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_pricing');
    }
};
