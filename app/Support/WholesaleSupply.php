<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Support\Str;

/**
 * The reserved "supply vendor" that owns every wholesale (API-imported) product,
 * so imported items reuse the entire marketplace (storefront, buyer protection,
 * credential reveal, disputes, refunds) with no special-casing. Its display
 * name is what customers see; the real wholesaler name is never shown.
 */
class WholesaleSupply
{
    public const EMAIL = 'supply@valusplus.system';
    public const DISPLAY_NAME = 'Valusplus Supply';

    /** Get (or lazily create) the reserved supply vendor. */
    public static function vendor(): Vendor
    {
        $user = User::firstOrCreate(
            ['email' => self::EMAIL],
            [
                'name' => self::DISPLAY_NAME,
                'password' => bcrypt(Str::random(40)),
            ],
        );

        // Keep it a locked-down system account (never used to sign in).
        if ($user->status !== UserStatus::Suspended || $user->role !== UserRole::User) {
            $user->forceFill(['role' => UserRole::User, 'status' => UserStatus::Suspended])->save();
        }

        return Vendor::firstOrCreate(
            ['user_id' => $user->id],
            [
                'display_name' => self::DISPLAY_NAME,
                'status' => VendorStatus::Active,
                'tier' => VendorTier::Tier1,
                'approved_at' => now(),
            ],
        );
    }

    public static function vendorId(): int
    {
        return self::vendor()->id;
    }
}
