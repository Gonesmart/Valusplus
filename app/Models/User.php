<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// NOTE: intentionally does NOT implement MustVerifyEmail, signup is frictionless
// (no email-verification link/step). Users register and can use the app immediately.
#[Fillable(['name', 'email', 'password', 'phone'])]
#[Hidden(['password', 'remember_token', 'api_key'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'notifications_read_at' => 'datetime',
            'read_notifications' => 'array',
            'section_seen_at' => 'array',
            'password' => 'hashed',
            'balance' => 'decimal:4',
            'role' => UserRole::class,
            'status' => UserStatus::class,
            'deletion_requested_at' => 'datetime',
        ];
    }

    /** A customer has an open account-deletion request awaiting admin approval. */
    public function hasRequestedDeletion(): bool
    {
        return $this->deletion_requested_at !== null;
    }

    /**
     * Perform the actual deletion: de-identify + disable login rather than
     * dropping the row, so the financial ledger (orders/deposits/transactions)
     * is never orphaned. Personal details are scrubbed, the password is
     * randomised, the account is banned, and any pending request is cleared.
     */
    public function anonymizeAndBan(): void
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'valusplus.online';

        $this->forceFill([
            'name' => 'Deleted account',
            'email' => 'deleted_'.$this->id.'@deleted.'.$host,
            'email_verified_at' => null,
            'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(48)),
            'status' => UserStatus::Banned,
            'deletion_requested_at' => null,
        ])->save();
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<ApiKey, $this> */
    public function apiKeys(): HasMany
    {
        return $this->hasMany(ApiKey::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return HasMany<Deposit, $this> */
    public function deposits(): HasMany
    {
        return $this->hasMany(Deposit::class);
    }

    /** @return HasMany<VirtualAccount, $this> */
    public function virtualAccounts(): HasMany
    {
        return $this->hasMany(VirtualAccount::class);
    }

    /** @return HasMany<Favorite, $this> */
    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    /** @return HasMany<EsimOrder, $this> */
    public function esimOrders(): HasMany
    {
        return $this->hasMany(EsimOrder::class);
    }

    /** @return HasMany<EsimProfile, $this> */
    public function esimProfiles(): HasMany
    {
        return $this->hasMany(EsimProfile::class);
    }

    /** @return HasOne<Vendor, $this> */
    public function vendor(): HasOne
    {
        return $this->hasOne(Vendor::class);
    }

    /** @return HasMany<VendorApplication, $this> */
    public function vendorApplications(): HasMany
    {
        return $this->hasMany(VendorApplication::class);
    }

    /** @return HasMany<MarketplaceOrder, $this> */
    public function marketplacePurchases(): HasMany
    {
        return $this->hasMany(MarketplaceOrder::class, 'buyer_id');
    }

    /**
     * An approved, active vendor can reach the vendor dashboard. Admin status
     * is separate; being an admin does not by itself make someone a vendor.
     */
    public function isVendor(): bool
    {
        return $this->vendor !== null && $this->vendor->isActive();
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * Stamp a History section (orders/deposits/transactions) as just viewed, so
     * its sidebar badge clears. Called from each section's index page.
     */
    public function markSectionSeen(string $section): void
    {
        $seen = $this->section_seen_at ?? [];
        // Stamp in the SAME format the created_at column uses ('Y-m-d H:i:s'), so
        // the sidebar-badge query's lexicographic `created_at > seen` compare is
        // apples-to-apples. An ISO string (with 'T'/'Z'/microseconds) compares
        // wrong against the DB datetime and makes the badge non-deterministic.
        $seen[$section] = now()->format('Y-m-d H:i:s');
        $this->section_seen_at = $seen;
        $this->save();

        // The sidebar counts are cached per user; clear it so opening a section
        // clears its badge immediately. Guarded, caching is best-effort.
        try {
            \Illuminate\Support\Facades\Cache::forget("chrome:sidebar:v2:{$this->id}");
        } catch (\Throwable) {
            // ignore, the 30s TTL will refresh it anyway
        }
    }
}
