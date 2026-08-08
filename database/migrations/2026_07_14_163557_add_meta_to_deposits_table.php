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
        Schema::table('deposits', function (Blueprint $table) {
            // Gateway-specific details, e.g. the bank-transfer account number,
            // bank name, and total-to-transfer returned by TransactPay's Pay
            // Order step. Kept as JSON so card/other methods can reuse it later.
            $table->json('meta')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->dropColumn('meta');
        });
    }
};
