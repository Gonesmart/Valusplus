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
        Schema::create('deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('gateway')->default('transactpay');
            $table->string('gateway_reference')->unique();
            // Money in is NGN (TransactPay); wallet is USD — this row is the audit
            // trail for that conversion since the rate changes over time.
            $table->decimal('amount_ngn', 12, 2);
            $table->decimal('fee_ngn', 12, 2)->default(0);
            $table->decimal('net_amount_ngn', 12, 2);
            // usd_ngn_rate + buffer, as read from settings at conversion time.
            $table->decimal('rate_applied', 10, 4);
            $table->decimal('amount_usd', 12, 4);
            $table->enum('method', ['card', 'bank_transfer', 'virtual_account'])->default('card');
            $table->enum('status', ['pending', 'completed', 'failed'])->default('pending');
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deposits');
    }
};
