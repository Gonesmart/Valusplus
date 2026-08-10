<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotency store for the SMS API's money-moving endpoints (POST orders).
 * A retry of the SAME client Idempotency-Key returns the SAME stored result
 * instead of creating a second order/charge. Unique per (user, key). The row
 * is reserved before the purchase runs and filled with the result after, a
 * still-null order_id means "in progress", so a concurrent retry gets 409.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('operation');
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('response_code')->default(0);
            $table->json('response')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
