<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Widens `deposits.status` to add `expired` and `refunded` — NOWPayments
     * statuses that `DepositService::creditCrypto()` previously left recorded
     * only in `meta.nowpayments_status`, with the column itself stuck on
     * `pending` forever. That made a dead crypto deposit indistinguishable
     * from one still genuinely awaiting payment, permanently inflating the
     * admin "Pending" KPI/alert. `waiting`/`confirming`/`sending` are
     * unaffected — those are legitimately still in-flight and correctly stay
     * `pending`; only the two terminal-but-uncredited NOWPayments statuses
     * get a dedicated column value.
     */
    public function up(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->enum('status', ['pending', 'completed', 'failed', 'partially_paid', 'expired', 'refunded'])
                ->default('pending')
                ->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->enum('status', ['pending', 'completed', 'failed', 'partially_paid'])
                ->default('pending')
                ->change();
        });
    }
};
