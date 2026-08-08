<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * markup_value was sized decimal(5,2) (max 999.99) back when it only ever
     * held a percentage. Flat naira markups now share the column and routinely
     * need four figures — a plain "1000" overflowed and threw SQLSTATE[22003]
     * as a bare 500. Widened to decimal(10,2) (max 99,999,999.99), well past
     * the ₦100,000 application-level ceiling in PricingCalculator, so a future
     * ceiling change doesn't also require a migration.
     */
    public function up(): void
    {
        Schema::table('service_pricing', function (Blueprint $table) {
            $table->decimal('markup_value', 10, 2)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_pricing', function (Blueprint $table) {
            $table->decimal('markup_value', 5, 2)->nullable()->change();
        });
    }
};
