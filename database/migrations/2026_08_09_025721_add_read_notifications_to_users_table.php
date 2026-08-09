<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Stable keys of individual notifications the user has read (by
            // clicking them). Complements notifications_read_at, which is the
            // bulk "mark all as read" cutoff.
            $table->json('read_notifications')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('read_notifications');
        });
    }
};
