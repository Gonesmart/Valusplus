<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Mail\ProductListedAdminMail;
use App\Mail\VendorAppliedAdminMail;
use App\Models\MarketplaceCategory;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Admins are alerted (email + in-app bell) when a user applies to be a vendor
 * and when a vendor lists a product. Email is best-effort via AdminNotifier;
 * these tests assert the mail is dispatched to the admins.
 */
class AdminAlertNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.feature_enabled' => true]);
    }

    public function test_vendor_application_emails_admins(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('vendor.apply.store'), [
            'display_name' => 'Acme Digital',
            'product_type' => 'VPN accounts',
            'description' => 'Authorised reseller of VPN subscriptions.',
            'rights_attested' => '1',
        ])->assertRedirect(route('vendor.apply'));

        Mail::assertSent(VendorAppliedAdminMail::class, fn ($mail) => $mail->hasTo($admin->email));
    }

    public function test_product_listing_emails_admins(): void
    {
        Mail::fake();
        Storage::fake('public');
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
        $user = User::factory()->create();
        Vendor::create([
            'user_id' => $user->id, 'display_name' => 'Vendor', 'status' => VendorStatus::Active,
            'tier' => VendorTier::Tier1, 'approved_at' => now(),
        ]);
        $category = MarketplaceCategory::firstOrCreate(['slug' => 'vpn'], ['name' => 'VPN', 'is_active' => true]);

        // Create the draft, add an account, then submit for review, that's what
        // alerts admins (a bare draft does not).
        $this->actingAs($user)->post(route('vendor.products.store'), [
            'name' => 'Premium VPN', 'category_id' => $category->id,
            'description' => 'A VPN account', 'price_ngn' => 5000, 'rights_attested' => '1',
            'image' => UploadedFile::fake()->image('cover.jpg'),
        ])->assertRedirect();

        $product = \App\Models\MarketplaceProduct::firstWhere('name', 'Premium VPN');
        Mail::assertNothingSent();

        $this->actingAs($user)->post(route('vendor.products.inventory.store', $product), [
            'username' => 'buyer@example.com', 'password' => 'hunter2', 'rights_attested' => '1',
        ]);
        $this->actingAs($user)->post(route('vendor.products.submit', $product))->assertRedirect();

        Mail::assertSent(ProductListedAdminMail::class, fn ($mail) => $mail->hasTo($admin->email));
    }

    public function test_pending_application_shows_in_admin_bell_and_sidebar(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('vendor.apply.store'), [
            'display_name' => 'Acme Digital',
            'product_type' => 'VPN accounts',
            'description' => 'Authorised reseller.',
            'rights_attested' => '1',
        ]);

        // The admin sidebar badge (composer) reflects the pending application.
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Vendor Applications');
    }
}
