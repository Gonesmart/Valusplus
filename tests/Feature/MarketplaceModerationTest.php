<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Mail\ProductApprovedMail;
use App\Mail\ProductRejectedMail;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Product moderation: a vendor's product is created Pending and only goes live
 * when an admin approves it. Vendors cannot self-approve; the vendor is emailed
 * on the admin's decision.
 */
class MarketplaceModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.feature_enabled' => true]);
    }

    /** @return array{0: User, 1: Vendor} */
    private function vendorUser(): array
    {
        $user = User::factory()->create();
        $vendor = Vendor::create([
            'user_id' => $user->id, 'display_name' => 'Vendor', 'status' => VendorStatus::Active,
            'tier' => VendorTier::Tier1, 'approved_at' => now(),
        ]);

        return [$user, $vendor];
    }

    private function category(): MarketplaceCategory
    {
        return MarketplaceCategory::firstOrCreate(['slug' => 'vpn'], ['name' => 'VPN', 'is_active' => true]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    private function makeProduct(Vendor $vendor, ProductStatus $status): MarketplaceProduct
    {
        return MarketplaceProduct::create([
            'vendor_id' => $vendor->id, 'category_id' => $this->category()->id,
            'name' => 'Premium VPN', 'slug' => 'premium-vpn-'.uniqid(),
            'description' => 'A VPN account', 'price_ngn' => 5000, 'status' => $status,
            // Every product carries an image; seed one so edits don't require re-upload.
            'image_path' => 'products/seed.jpg',
        ]);
    }

    public function test_new_product_is_saved_as_draft_not_live(): void
    {
        Storage::fake('public');
        [$user] = $this->vendorUser();

        $this->actingAs($user)->post(route('vendor.products.store'), [
            'name' => 'Premium VPN', 'category_id' => $this->category()->id,
            'description' => 'A VPN account', 'price_ngn' => 5000, 'rights_attested' => '1',
            'image' => UploadedFile::fake()->image('cover.jpg'),
        ])->assertRedirect();

        $product = MarketplaceProduct::firstWhere('name', 'Premium VPN');
        $this->assertSame(ProductStatus::Draft, $product->status);
    }

    public function test_submit_requires_an_account_then_moves_to_pending(): void
    {
        [$user, $vendor] = $this->vendorUser();
        $product = $this->makeProduct($vendor, ProductStatus::Draft);

        // With no accounts, submit is blocked.
        $this->actingAs($user)->post(route('vendor.products.submit', $product))
            ->assertRedirect();
        $this->assertSame(ProductStatus::Draft, $product->fresh()->status);

        // Add an account, then submit succeeds and enters the review queue.
        $this->actingAs($user)->post(route('vendor.products.inventory.store', $product), [
            'username' => 'buyer@example.com', 'password' => 'hunter2', 'rights_attested' => '1',
        ]);

        $this->actingAs($user)->post(route('vendor.products.submit', $product))->assertRedirect();
        $this->assertSame(ProductStatus::Pending, $product->fresh()->status);
    }

    public function test_admin_approval_makes_it_active_and_emails_vendor(): void
    {
        Mail::fake();
        [$user, $vendor] = $this->vendorUser();
        $product = $this->makeProduct($vendor, ProductStatus::Pending);

        $this->actingAs($this->admin())
            ->post(route('admin.marketplace.products.approve', $product))
            ->assertRedirect();

        $this->assertSame(ProductStatus::Active, $product->fresh()->status);
        Mail::assertSent(ProductApprovedMail::class, fn ($m) => $m->hasTo($user->email));
    }

    public function test_admin_rejection_sets_status_and_emails_vendor(): void
    {
        Mail::fake();
        [$user, $vendor] = $this->vendorUser();
        $product = $this->makeProduct($vendor, ProductStatus::Pending);

        $this->actingAs($this->admin())
            ->post(route('admin.marketplace.products.reject', $product), ['reason' => 'Not authorised to resell'])
            ->assertRedirect();

        $fresh = $product->fresh();
        $this->assertSame(ProductStatus::Rejected, $fresh->status);
        $this->assertSame('Not authorised to resell', $fresh->rejection_reason);
        Mail::assertSent(ProductRejectedMail::class, fn ($m) => $m->hasTo($user->email));
    }

    public function test_vendor_cannot_self_approve_via_update(): void
    {
        [$user, $vendor] = $this->vendorUser();
        $product = $this->makeProduct($vendor, ProductStatus::Pending);

        $this->actingAs($user)->put(route('vendor.products.update', $product), [
            'name' => 'Premium VPN', 'price_ngn' => 5000, 'description' => 'edited',
            'status' => 'active',
        ])->assertRedirect();

        // Still Pending; a vendor can never flip their own product live.
        $this->assertSame(ProductStatus::Pending, $product->fresh()->status);
    }

    public function test_vendor_can_delete_their_product(): void
    {
        [$user, $vendor] = $this->vendorUser();
        $product = $this->makeProduct($vendor, ProductStatus::Pending);

        $this->actingAs($user)->delete(route('vendor.products.destroy', $product))->assertRedirect();

        $this->assertModelMissing($product);
    }

    public function test_admin_can_delete_a_product(): void
    {
        [, $vendor] = $this->vendorUser();
        $product = $this->makeProduct($vendor, ProductStatus::Active);

        $this->actingAs($this->admin())->delete(route('admin.marketplace.products.destroy', $product))->assertRedirect();

        $this->assertModelMissing($product);
    }
}
