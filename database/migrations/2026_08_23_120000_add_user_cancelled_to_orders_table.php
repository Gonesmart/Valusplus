<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Distinguishes a customer-initiated cancel (the "Cancel this order" button,
 * available after the number has been pending 5 minutes with no code) from an
 * admin or system cancel. Pairs with the existing provider_cancelled flag.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('user_cancelled')->default(false)->after('provider_cancelled');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('user_cancelled');
        });
    }
};
