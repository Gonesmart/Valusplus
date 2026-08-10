<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A normal user's request to become a marketplace vendor (MASTER §4).
 * Applications are reviewed and manually approved by an admin, never
 * auto-approved. A rights/anti-fraud attestation is captured at apply time so
 * there is a record that the applicant agreed to sell only accounts they are
 * authorised to resell.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('display_name');
            $table->string('product_type');            // category/type they want to sell
            $table->text('description');
            $table->text('links')->nullable();         // storefronts/samples for review
            $table->text('extra')->nullable();
            $table->string('status', 16)->default('pending'); // VendorApplicationStatus
            // Anti-fraud: the applicant attested they have the right to resell.
            $table->boolean('rights_attested')->default(false);
            $table->text('admin_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_applications');
    }
};
