<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Safety net for messy provider catalogue data. country_code was string(8)
 * assuming Alpha-2 ISO codes, but providers sometimes put longer values in the
 * ISO field (eSIM Go reuses it for region names like "Caribbean"). The adapter
 * now guards that field, but widen the column too so a stray value can never
 * abort a whole catalogue sync with a truncation error.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('esim_plans', function (Blueprint $table) {
            $table->string('country_code', 16)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('esim_plans', function (Blueprint $table) {
            $table->string('country_code', 8)->nullable()->change();
        });
    }
};
