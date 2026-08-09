<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-section "last opened" timestamps for the sidebar History badges
 * (orders / deposits / transactions). A badge counts rows created since the
 * user last opened that section, so opening it clears the badge, and later
 * activity brings it back, an inbox, not a running total.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('section_seen_at')->nullable()->after('read_notifications');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('section_seen_at');
        });
    }
};
