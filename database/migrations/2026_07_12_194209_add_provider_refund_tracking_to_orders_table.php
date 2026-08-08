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
        Schema::table('orders', function (Blueprint $table) {
            // Whether the provider actually gave us the cost back on a refunded
            // order — distinct from refund_processed, which only tracks whether
            // the USER's wallet was refunded. Defaults false: we assume we ate
            // the cost unless the provider's response explicitly confirms a refund
            // (e.g. SMSPool's status 6 / "This order has been refunded").
            $table->boolean('provider_refunded')->default(false)->after('refund_processed');
            // The amount the provider actually returned to us, when known. Null
            // when provider_refunded is false. Providers don't return a parsed
            // numeric partial-refund figure in the response shapes we have on
            // file, so this assumes full-cost recovery whenever set.
            $table->decimal('provider_refund_amount', 10, 4)->nullable()->after('provider_refunded');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['provider_refunded', 'provider_refund_amount']);
        });
    }
};
