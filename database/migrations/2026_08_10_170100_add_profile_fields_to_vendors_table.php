<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendor profile (MASTER §3 VENDOR: "Vendor Profile"). A short public bio shown
 * on the storefront, and a saved default payout account so the vendor does not
 * retype their bank details on every payout request. Both optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->text('bio')->nullable()->after('display_name');
            $table->text('payout_details')->nullable()->after('bio');
        });
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->dropColumn(['bio', 'payout_details']);
        });
    }
};
