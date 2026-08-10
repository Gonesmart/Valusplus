<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A buyer dispute against a marketplace order (MASTER §17). One active dispute
 * per order (enforced in the service by checking for an existing active row);
 * while Open/Under Review the order's vendor earning is frozen and cannot
 * release. An admin resolves it for the vendor (release) or the buyer (refund).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_disputes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('marketplace_orders')->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users');
            $table->foreignId('vendor_id')->constrained('vendors');
            $table->string('status', 20)->default('open'); // DisputeStatus
            $table->text('reason');
            $table->text('resolution_notes')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'status']);
            $table->index(['order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_disputes');
    }
};
