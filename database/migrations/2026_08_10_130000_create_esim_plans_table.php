<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Normalised eSIM data plans, synced from each provider's catalogue on a
 * schedule (never polled per page view, both providers warn against that).
 * Money is stored in USD internally (provider_cost + customer_price), exactly
 * like the SMS service_pricing table; NGN is display-only via PricingCalculator.
 *
 * Provider identity is a GENERIC `provider` column ('esim_access'/'esim_go'),
 * never a provider-named load-bearing column (the RockySMS daisy_activation_id
 * trap). New rows import inactive for admin review + markup, mirroring SMS sync.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('esim_plans', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32);              // esim_access | esim_go
            $table->string('provider_plan_code');        // packageCode / bundleName
            $table->string('slug')->nullable();
            $table->string('name');
            $table->text('description')->nullable();

            // Coverage. Country codes are Alpha-2 ISO where available; a plan
            // may be regional/global (country_code null, region set).
            $table->string('country_code', 8)->nullable();
            $table->string('country_name')->nullable();
            $table->string('region')->nullable();

            // Data allowance in BYTES (both providers report bytes); unlimited
            // flags a metered-but-unthrottled plan where volume is not a cap.
            $table->unsignedBigInteger('data_amount_bytes')->nullable();
            $table->boolean('unlimited')->default(false);
            $table->unsignedInteger('duration_days')->nullable();
            $table->string('speed')->nullable();         // e.g. "4G/5G"

            // Money, USD. provider_cost is what the provider charges us and is
            // NEVER overwritten by markup (MASTER §38). customer_price is the
            // derived sell price; markup mirrors service_pricing's columns so
            // the same PricingCalculator drives both.
            $table->decimal('provider_cost', 12, 4)->default(0);
            $table->string('currency', 8)->default('USD');
            $table->string('markup_type', 16)->nullable();   // percent | flat | null=global default
            $table->decimal('markup_value', 12, 2)->nullable();
            $table->decimal('customer_price', 12, 4)->default(0);

            $table->boolean('supports_topup')->default(false);
            $table->boolean('is_active')->default(false);
            $table->timestamp('last_synced_at')->nullable();

            // Full provider row for anything we don't model yet (audit/debug).
            $table->json('raw')->nullable();

            $table->timestamps();

            $table->unique(['provider', 'provider_plan_code']);
            $table->index(['is_active', 'country_code']);
            $table->index('region');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esim_plans');
    }
};
