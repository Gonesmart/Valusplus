<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the NOWPayments (crypto/USDT) rail alongside the existing
     * TransactPay (NGN) one. `amount_ngn`/`net_amount_ngn`/`rate_applied` are
     * genuinely inapplicable to a crypto deposit — no NGN leg, no FX rate —
     * so they go nullable rather than being forced to hold a meaningless 0.
     * `amount_usd` (already NOT NULL) is unchanged and is what crypto uses.
     *
     * An additive ALTER TABLE, not an edit to the original create-table
     * migration: the demo database already has real TransactPay deposit rows
     * from earlier sandbox work, and editing an already-run migration
     * wouldn't touch that live table without a migrate:fresh (which would
     * wipe that history).
     */
    public function up(): void
    {
        Schema::table('deposits', function (Blueprint $table) {
            $table->decimal('amount_ngn', 12, 2)->nullable()->change();
            $table->decimal('net_amount_ngn', 12, 2)->nullable()->change();
            $table->decimal('rate_applied', 10, 4)->nullable()->change();

            // NOWPayments' own payment_id — distinct from gateway_reference
            // (our locally-generated reference, set at initiateCrypto() time
            // before NOWPayments has assigned anything).
            $table->string('provider_payment_id')->nullable()->after('gateway_reference');
            $table->string('pay_currency')->nullable()->after('amount_usd');
            $table->string('pay_address')->nullable()->after('pay_currency');
            // Crypto needs more precision than NGN's decimal(12,2).
            $table->decimal('pay_amount', 20, 8)->nullable()->after('pay_address');
            $table->decimal('actually_paid', 20, 8)->nullable()->after('pay_amount');
            // Repeat/top-up deposit to a previously-resolved address — passive,
            // audit-only, never independently credited (see DepositService).
            $table->string('parent_payment_id')->nullable()->after('actually_paid');
            // Groups multiple, independently-created payments that legitimately
            // fund one order — stored for admin correlation only.
            $table->string('purchase_id')->nullable()->after('parent_payment_id');
            $table->timestamp('expiration_estimate_date')->nullable()->after('purchase_id');

            $table->index('provider_payment_id');
            $table->index('parent_payment_id');
            $table->index('purchase_id');
        });

        Schema::table('deposits', function (Blueprint $table) {
            $table->enum('method', ['card', 'bank_transfer', 'virtual_account', 'crypto'])
                ->default('card')
                ->change();
            $table->enum('status', ['pending', 'completed', 'failed', 'partially_paid'])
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
            $table->dropIndex(['provider_payment_id']);
            $table->dropIndex(['parent_payment_id']);
            $table->dropIndex(['purchase_id']);

            $table->dropColumn([
                'provider_payment_id',
                'pay_currency',
                'pay_address',
                'pay_amount',
                'actually_paid',
                'parent_payment_id',
                'purchase_id',
                'expiration_estimate_date',
            ]);
        });

        Schema::table('deposits', function (Blueprint $table) {
            $table->enum('method', ['card', 'bank_transfer', 'virtual_account'])->default('card')->change();
            $table->enum('status', ['pending', 'completed', 'failed'])->default('pending')->change();

            $table->decimal('amount_ngn', 12, 2)->nullable(false)->change();
            $table->decimal('net_amount_ngn', 12, 2)->nullable(false)->change();
            $table->decimal('rate_applied', 10, 4)->nullable(false)->change();
        });
    }
};
