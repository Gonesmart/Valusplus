<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A vendor payout request (MASTER §16). Vendor money is NGN-canonical. A
 * Requested payout reserves the amount out of the vendor's available (released)
 * balance so it can't be requested twice; an admin settles out-of-band and marks
 * it Paid, or Rejects it (the amount returns to available). We never auto-pay.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->decimal('amount_ngn', 12, 2);
            $table->string('status', 16)->default('requested'); // PayoutStatus
            $table->text('destination');   // vendor-supplied bank/settlement details
            $table->text('admin_notes')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_payouts');
    }
};
