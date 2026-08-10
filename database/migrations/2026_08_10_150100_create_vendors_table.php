<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An approved vendor (MASTER §3). A vendors row exists ONLY once an admin
 * approves the user's application; its presence + Active status is what grants
 * seller access (EnsureUserIsVendor). Tier is derived from auditable qualifying
 * sales (MASTER §15); the column is a cache, recomputed by the tier service,
 * never the sole source of truth.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('display_name');
            $table->string('status', 16)->default('active');   // VendorStatus
            $table->string('tier', 16)->default('tier1');      // VendorTier (cache)
            // Cache of qualifying sales in NGN that drives the tier; recomputed
            // from the ledger, shown on the dashboard. Never trusted for money.
            $table->decimal('qualifying_sales_ngn', 14, 2)->default(0);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendors');
    }
};
