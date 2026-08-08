<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Durable audit trail for sensitive admin actions (e.g. provider API-key
 * changes). Records WHO did WHAT to WHICH subject and WHEN — deliberately
 * never the value itself, so this table is safe even though it is not
 * encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');   // e.g. provider_key.updated
            $table->string('subject')->nullable(); // e.g. smspool_api_key — NEVER the value
            $table->timestamps();

            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
