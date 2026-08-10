<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Individual account records for a product (MASTER §8-10). CREDENTIAL SECURITY
 * (MASTER §9): the secret fields (password, email_password, auth_key) are
 * ENCRYPTED AT REST via the model's 'encrypted' casts, so they are ciphertext
 * in the DB and any raw dump. Only the purchaser of a completed order may ever
 * read them, enforced in the controller, never on a public/search surface.
 *
 * Allocation is atomic (MASTER §10): a purchase row-locks one Available item
 * and moves it to Sold in a single transaction, so two buyers can never receive
 * the same account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('marketplace_products')->cascadeOnDelete();
            $table->string('status', 16)->default('available'); // InventoryStatus

            // Identifiers / link, access-controlled but not secret.
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('account_link')->nullable();

            // Secrets, encrypted at rest (ciphertext columns → text).
            $table->text('password')->nullable();
            $table->text('email_password')->nullable();
            $table->text('auth_key')->nullable();

            // The order that bought this item (plain column to avoid a circular
            // FK with marketplace_orders; the order's inventory_id is the FK).
            $table->unsignedBigInteger('order_id')->nullable();
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            // Vendor attested they own/are authorised to resell this account.
            $table->boolean('rights_attested')->default(false);
            $table->timestamps();

            $table->index(['product_id', 'status']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_inventory');
    }
};
