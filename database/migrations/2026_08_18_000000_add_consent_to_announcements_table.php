<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional consent gate on the announcement popup: when `require_consent`
     * is on, the customer must tick a checkbox (labelled by `consent_text`)
     * before the popup can be dismissed, there is no close button, no
     * backdrop-click, and no button dismissal until they consent.
     */
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->boolean('require_consent')->default(false)->after('is_active');
            $table->string('consent_text', 255)->nullable()->after('require_consent');
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn(['require_consent', 'consent_text']);
        });
    }
};
