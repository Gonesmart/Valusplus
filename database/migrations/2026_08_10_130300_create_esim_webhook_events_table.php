<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Raw log of every eSIM provider webhook, same trust model as the SMS/payment
 * webhooks (MASTER §40): the webhook is a TRIGGER only. We log it, then
 * re-verify against the provider before changing any order/profile/money state.
 * `processed` means we acted on it, not merely "received". A unique key on
 * (source, event_type, provider_reference) makes replays idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('esim_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('source', 32);                 // esim_access | esim_go
            $table->string('event_type', 48)->nullable(); // ORDER_STATUS / ESIM_STATUS / DATA_USAGE / ...
            $table->string('provider_reference')->nullable(); // orderNo / iccid
            $table->string('transaction_id', 64)->nullable(); // our order ref when echoed back
            $table->json('payload')->nullable();
            $table->boolean('verified')->default(false);
            $table->boolean('processed')->default(false);
            $table->timestamps();

            $table->unique(['source', 'event_type', 'provider_reference'], 'esim_webhook_dedupe');
            $table->index('transaction_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esim_webhook_events');
    }
};
