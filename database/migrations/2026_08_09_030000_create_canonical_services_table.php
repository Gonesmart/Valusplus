<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The canonical (provider-agnostic) catalogue layer. One row per real-world
 * service (e.g. "WhatsApp"), independent of how each upstream provider codes
 * it. Per-provider `services` rows link up to a canonical service via
 * services.canonical_service_id, so the storefront can show one item and the
 * order engine can pick the cheapest in-stock provider fulfilling it.
 *
 * `slug` is a normalized alphanumeric key (e.g. "whatsapp") used both as the
 * stable grouping key the auto-mapper dedupes on and as a URL-safe handle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canonical_services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('category')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('canonical_services');
    }
};
