<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An eSIM order: one customer purchase (or top-up) of one plan. Money mirrors
 * the SMS `orders` table (amount_paid / provider_cost / profit, all USD) and
 * the same refund-tracking fields, so ProfitLoss reporting can treat both.
 *
 * `transaction_id` is OUR idempotency anchor (MASTER §24/§39): it is generated
 * once per internal order, sent to the provider as their idempotency key, and
 * is unique here so a retry/timeout can never create two provider purchases.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('esim_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            // Our idempotency key, also sent to the provider. Unique so a retry
            // reuses the same order instead of provisioning twice.
            $table->string('transaction_id', 64)->unique();
            // The provider's own reference, filled once they accept (nullable
            // until then, and never named after a specific provider).
            $table->string('provider_order_ref')->nullable();
            $table->foreignId('esim_plan_id')->constrained('esim_plans');

            $table->decimal('amount_paid', 12, 4)->default(0);   // USD charged to wallet
            $table->decimal('provider_cost', 12, 4)->default(0); // USD we owe the provider
            $table->decimal('profit', 12, 4)->default(0);

            $table->string('status', 24)->default('pending');    // EsimOrderStatus
            $table->text('failure_reason')->nullable();
            $table->boolean('is_topup')->default(false);
            // For a top-up, the ICCID being recharged (the existing profile).
            $table->string('topup_iccid')->nullable();

            // Refund tracking, same semantics as SMS orders: the customer is
            // always made whole; provider_refunded records whether the provider
            // gave US the cost back (drives real-loss accounting).
            $table->boolean('refund_pending')->default(false);
            $table->boolean('refund_processed')->default(false);
            $table->boolean('provider_refunded')->default(false);
            $table->decimal('provider_refund_amount', 12, 4)->nullable();

            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index('provider');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esim_orders');
    }
};
