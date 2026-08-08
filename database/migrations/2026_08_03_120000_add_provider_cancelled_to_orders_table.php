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
            // Whether the provider's cancelOrder() call itself succeeded —
            // NOT whether the provider refunded us. Null means a cancel was
            // never attempted on this order (e.g. it completed normally).
            // See OrderService::cancelAtProvider() for why this is never used
            // to infer provider_refunded.
            $table->boolean('provider_cancelled')->nullable()->after('provider_refund_amount');
            // When this order actually transitioned to Cancelled — set once,
            // in refundOrder(), only when terminalStatus is Cancelled.
            // Deliberately NOT updated_at: updated_at is rewritten by any
            // later write to the row (a status poll, an admin touch, a
            // backfill), so counting "cancellations in the last hour" on it
            // would silently re-arm the rolling-hour cap on an order
            // cancelled long ago. cancelled_at is written exactly once and
            // never touched again, so it means what the rate limit needs it
            // to mean.
            $table->timestamp('cancelled_at')->nullable()->after('provider_cancelled');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['provider_cancelled', 'cancelled_at']);
        });
    }
};
