<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            // Plain text only — rendered via nl2br(e()), never raw HTML. No rich
            // text / markdown parsing, so there is nothing here to sanitize.
            $table->text('body')->nullable();
            $table->string('button_1_label')->nullable();
            $table->string('button_1_url')->nullable();
            $table->string('button_2_label')->nullable();
            $table->string('button_2_url')->nullable();
            $table->boolean('is_active')->default(false);
            // Bumped on every admin save. Dismissal is remembered per-session
            // keyed to this version, so editing content shows it again to users
            // who already dismissed an older version.
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('announcements');
    }
};
