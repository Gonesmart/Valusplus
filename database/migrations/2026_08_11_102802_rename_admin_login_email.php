<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One-off: rebrand the admin login email from the old personal address to the
 * business address. Idempotent and safe:
 *  - no-op if the new address already exists (avoids a unique-constraint clash
 *    and re-running),
 *  - no-op if the old address isn't present (fresh installs / local seeds that
 *    already use the new email).
 */
return new class extends Migration
{
    private const OLD = 'ahamefulagoodness36@gmail.com';

    private const NEW = 'valusplus@gmail.com';

    public function up(): void
    {
        $newExists = DB::table('users')->where('email', self::NEW)->exists();

        if (! $newExists) {
            DB::table('users')->where('email', self::OLD)->update(['email' => self::NEW]);
        }
    }

    public function down(): void
    {
        $oldExists = DB::table('users')->where('email', self::OLD)->exists();

        if (! $oldExists) {
            DB::table('users')->where('email', self::NEW)->update(['email' => self::OLD]);
        }
    }
};
