<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * provider_payment_id (NOWPayments' own payment_id) must uniquely
     * identify a payment — a second deposit row created against the same
     * upstream ID would be a duplicate credit risk. The plain index added in
     * 2026_07_24_165213 is redundant once this unique one exists, so it's
     * dropped first. Column stays nullable: MySQL/MariaDB permit multiple
     * NULLs under a unique index, so existing TransactPay rows (which have
     * no provider_payment_id) are unaffected.
     *
     * parent_payment_id and purchase_id are deliberately left as plain
     * indexes — repeat deposits legitimately share a parent_payment_id, and
     * multiple payments legitimately share a purchase_id.
     */
    public function up(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->dropIndex(['provider_payment_id']);
            $table->unique('provider_payment_id');
        });
    }

    public function down(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->dropUnique(['provider_payment_id']);
            $table->index('provider_payment_id');
        });
    }
};
