<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The provisioned eSIM itself: the installation data a customer needs, plus
 * current usage. One profile per completed order (a top-up updates the existing
 * profile's plan window rather than creating a new one).
 *
 * Sensitive installation fields (activation code, QR URL, SM-DP+) are ENCRYPTED
 * at rest (cast 'encrypted' on the model, MASTER §37) and only ever shown to
 * the owning customer through an authorization gate.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('esim_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('esim_order_id')->constrained('esim_orders')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);

            // ICCID is the stable public identity of the SIM (not secret).
            $table->string('iccid')->nullable()->index();
            $table->string('imsi')->nullable();

            // Encrypted at rest: these let someone install the eSIM.
            $table->text('eid')->nullable();
            $table->text('activation_code')->nullable();     // Matching ID / LPA activation code
            $table->text('qr_code_url')->nullable();
            $table->text('smdp_address')->nullable();
            $table->text('apn')->nullable();

            $table->string('status', 32)->nullable();        // provider profile state (raw, admin-facing)

            // Usage snapshot (bytes), refreshed by webhook/reconcile. Kept on
            // the profile for MVP rather than a separate usages history table.
            $table->unsignedBigInteger('data_amount_bytes')->nullable();
            $table->unsignedBigInteger('data_used_bytes')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('usage_synced_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esim_profiles');
    }
};
