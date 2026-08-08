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
        Schema::create('webhook_logs', function (Blueprint $table) {
            $table->id();
            // Plain string, not a DB enum — same reasoning as the `provider` columns
            // elsewhere (services/countries/orders): adding a new source should never
            // require a schema migration, just a new WebhookSource case.
            $table->string('source');
            $table->json('payload');
            // TransactPay webhooks carry no documented HMAC/signature — `verified`
            // reflects whether we independently confirmed the event server-side
            // (e.g. via POST /payment/order/verify), not the raw payload's authenticity.
            $table->boolean('verified')->default(false);
            $table->boolean('processed')->default(false);
            $table->timestamps();

            $table->index(['source', 'processed']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_logs');
    }
};
