<?php

namespace Tests\Feature;

use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceInventory;
use App\Models\MarketplaceProduct;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Vendor product + inventory management, and the cross-vendor isolation rule
 * (MASTER §3): a vendor can never see or touch another vendor's data.
 */
class MarketplaceVendorProductTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.feature_enabled' => true]);
    }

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

    public function test_vendor_can_create_a_product_with_attestation(): void
    {
        Storage::fake('public');
        [$user] = $this->vendorUser();

        $this->actingAs($user)->post(route('vendor.products.store'), [
            'name' => 'Premium VPN', 'category_id' => $this->category()->id,
            'description' => 'A VPN account', 'price_ngn' => 5000, 'rights_attested' => '1',
            'image' => UploadedFile::fake()->image('cover.jpg'),
        ])->assertRedirect();

        $product = MarketplaceProduct::where('name', 'Premium VPN')->firstOrFail();
        $this->assertNotNull($product->image_path);
        Storage::disk('public')->assertExists($product->image_path);
    }

    public function test_product_creation_requires_an_image(): void
    {
        [$user] = $this->vendorUser();

        $this->actingAs($user)->post(route('vendor.products.store'), [
            'name' => 'No Image', 'category_id' => $this->category()->id,
            'description' => 'A VPN account', 'price_ngn' => 5000, 'rights_attested' => '1',
        ])->assertSessionHasErrors('image');

        $this->assertSame(0, MarketplaceProduct::count());
    }

    public function test_product_creation_requires_the_rights_attestation(): void
    {
        [$user] = $this->vendorUser();

        $this->actingAs($user)->post(route('vendor.products.store'), [
            'name' => 'X', 'category_id' => $this->category()->id, 'description' => 'y', 'price_ngn' => 100,
        ])->assertSessionHasErrors('rights_attested');

        $this->assertSame(0, MarketplaceProduct::count());
    }

    public function test_vendor_can_add_an_encrypted_account_to_inventory(): void
    {
        [$user, $vendor] = $this->vendorUser();
        $product = MarketplaceProduct::create([
            'vendor_id' => $vendor->id, 'category_id' => $this->category()->id, 'name' => 'P',
            'slug' => 'p', 'description' => 'd', 'price_ngn' => 1000, 'status' => 'active',
        ]);

        $this->actingAs($user)->post(route('vendor.products.inventory.store', $product), [
            'username' => 'acct', 'password' => 'pw123', 'rights_attested' => '1',
        ])->assertRedirect();

        $item = MarketplaceInventory::first();
        $this->assertSame('acct', $item->username);
        $this->assertSame('pw123', $item->password); // decrypts for the owner
        $this->assertTrue($item->rights_attested);
    }

    public function test_empty_account_is_rejected(): void
    {
        [$user, $vendor] = $this->vendorUser();
        $product = MarketplaceProduct::create([
            'vendor_id' => $vendor->id, 'category_id' => $this->category()->id, 'name' => 'P',
            'slug' => 'p', 'description' => 'd', 'price_ngn' => 1000, 'status' => 'active',
        ]);

        $this->actingAs($user)->post(route('vendor.products.inventory.store', $product), [
            'rights_attested' => '1',
        ])->assertSessionHas('error');

        $this->assertSame(0, MarketplaceInventory::count());
    }

    public function test_a_vendor_cannot_access_another_vendors_product(): void
    {
        [, $vendorA] = $this->vendorUser();
        [$userB] = $this->vendorUser();

        $product = MarketplaceProduct::create([
            'vendor_id' => $vendorA->id, 'category_id' => $this->category()->id, 'name' => 'A-only',
            'slug' => 'a-only', 'description' => 'd', 'price_ngn' => 1000, 'status' => 'active',
        ]);

        // Vendor B gets a 404, cannot view or add inventory to A's product.
        $this->actingAs($userB)->get(route('vendor.products.show', $product))->assertNotFound();
        $this->actingAs($userB)->post(route('vendor.products.inventory.store', $product), [
            'username' => 'x', 'rights_attested' => '1',
        ])->assertNotFound();
    }

    public function test_unsafe_preview_link_scheme_is_rejected(): void
    {
        [$user] = $this->vendorUser();

        $this->actingAs($user)->post(route('vendor.products.store'), [
            'name' => 'X', 'category_id' => $this->category()->id, 'description' => 'y',
            'price_ngn' => 100, 'preview_link' => 'javascript:alert(1)', 'rights_attested' => '1',
        ])->assertSessionHasErrors('preview_link');
    }

    public function test_deleting_a_product_with_orders_removes_it_but_keeps_buyer_history(): void
    {
        [$user, $vendor] = $this->vendorUser();
        $product = MarketplaceProduct::create([
            'vendor_id' => $vendor->id, 'category_id' => $this->category()->id, 'name' => 'Sold VPN',
            'slug' => 'sold-vpn', 'description' => 'd', 'price_ngn' => 1000, 'status' => 'active',
            'image_path' => 'products/seed.jpg',
        ]);
        $buyer = User::factory()->create();
        $order = \App\Models\MarketplaceOrder::create([
            'buyer_id' => $buyer->id, 'vendor_id' => $vendor->id, 'product_id' => $product->id,
            'amount_ngn' => 1000, 'amount_usd' => 1, 'status' => 'held',
        ]);

        $this->actingAs($user)->delete(route('vendor.products.destroy', $product))->assertRedirect();

        // Gone from the vendor's list and the storefront, but the row survives so
        // the buyer's order still resolves the product.
        $this->assertSoftDeleted($product);
        $this->assertSame(0, $vendor->products()->count());
        $this->assertSame('Sold VPN', $order->fresh()->product->name);
    }

    public function test_vendor_can_update_their_own_profile(): void
    {
        [$user, $vendor] = $this->vendorUser();

        $this->actingAs($user)->put(route('vendor.profile.update'), [
            'display_name' => 'Renamed Store',
            'bio' => 'Fast delivery, genuine accounts.',
            'payout_details' => 'GTBank 0123456789, Renamed Store',
        ])->assertRedirect();

        $vendor->refresh();
        $this->assertSame('Renamed Store', $vendor->display_name);
        $this->assertSame('Fast delivery, genuine accounts.', $vendor->bio);
        $this->assertSame('GTBank 0123456789, Renamed Store', $vendor->payout_details);
    }
}
