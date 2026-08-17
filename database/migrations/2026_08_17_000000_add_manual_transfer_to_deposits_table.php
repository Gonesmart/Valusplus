<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the manual bank-transfer rail: the customer transfers to an
     * admin-set account, uploads a receipt, and an admin reviews it before
     * anything is credited. There is no gateway to re-verify against, so the
     * admin's approval IS the trust anchor for this rail (unlike TransactPay /
     * NOWPayments, where approval only re-checks the gateway).
     *
     * `receipt_path` holds the uploaded proof on the private disk (never a
     * public URL, receipts carry the customer's own bank details). `reviewed_at`
     * / `reviewed_by` record who actioned the manual approve/reject and when.
     */
    public function up(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->string('receipt_path')->nullable()->after('meta');
            $table->timestamp('reviewed_at')->nullable()->after('receipt_path');
            $table->foreignId('reviewed_by')->nullable()->after('reviewed_at')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('deposits', function (Blueprint $table) {
            $table->enum('method', ['card', 'bank_transfer', 'virtual_account', 'crypto', 'manual_transfer'])
                ->default('card')
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['receipt_path', 'reviewed_at']);
        });

        Schema::table('deposits', function (Blueprint $table) {
            $table->enum('method', ['card', 'bank_transfer', 'virtual_account', 'crypto'])
                ->default('card')
                ->change();
        });
    }
};
