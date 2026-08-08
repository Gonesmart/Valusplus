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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // 'smspool' or 'getatext'.
            $table->string('provider');
            // Generic order/activation id from whichever provider fulfilled this order.
            // Deliberately NOT provider-named (e.g. no `daisy_activation_id`) — RockySMS
            // had a provider-specific column load-bearing for every provider, which is
            // exactly the trap this column name avoids.
            $table->string('provider_order_id');
            $table->foreignId('service_id')->constrained();
            $table->foreignId('country_id')->constrained();
            $table->string('phone_number');
            // All USD — snapshot at purchase time, independent of the NGN rate later.
            $table->decimal('cost', 10, 4);
            $table->decimal('user_price', 10, 4);
            $table->decimal('profit', 10, 4);
            $table->enum('status', ['pending', 'completed', 'cancelled', 'expired', 'refunded'])
                ->default('pending');
            $table->string('code')->nullable();
            $table->string('full_code')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('refund_pending')->default(false);
            $table->boolean('refund_processed')->default(false);
            $table->timestamps();

            $table->unique(['provider', 'provider_order_id']);
            $table->index(['user_id', 'status']);
            $table->index(['provider', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
