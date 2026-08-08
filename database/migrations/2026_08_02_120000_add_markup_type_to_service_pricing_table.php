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
        Schema::table('service_pricing', function (Blueprint $table) {
            // Default MUST stay 'percent' — 70,345 existing rows never had a
            // type, and their markup_value has always been read as a
            // percentage (PricingCalculator::calculateUserPrice()). Defaulting
            // to 'percent' means every untouched row prices identically to
            // before this migration, with no backfill required.
            $table->string('markup_type', 10)->default('percent')->after('markup_value');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_pricing', function (Blueprint $table) {
            $table->dropColumn('markup_type');
        });
    }
};
