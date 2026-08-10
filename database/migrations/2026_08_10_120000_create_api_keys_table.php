<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * API keys for the public SMS reseller API. The raw secret is NEVER stored,
 * only its SHA-256 hash (key_hash, unique + indexed for O(1) auth lookup). A
 * key belongs to a User and spends that user's existing wallet, no second
 * money system. Scopes/rate-limit/IP-allowlist are per key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('key_hash', 64)->unique();
            // Display-only, so the owner can recognise a key without the secret.
            $table->string('prefix', 16);
            $table->string('last_four', 4);
            $table->json('scopes')->nullable();
            // Per-minute override; null = use the endpoint's default limiter.
            $table->unsignedInteger('rate_limit')->nullable();
            $table->json('allowed_ips')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_keys');
    }
};
