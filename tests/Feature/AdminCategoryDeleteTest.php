<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Enums\UserRole;
use App\Enums\VendorStatus;
use App\Enums\VendorTier;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin can delete a marketplace category, but not one that still has products
 * (that would orphan them) — those must be moved or the category deactivated.
 */
class AdminCategoryDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    public function test_admin_can_delete_an_empty_category(): void
    {
        $category = MarketplaceCategory::create(['name' => 'Temp', 'slug' => 'temp', 'is_active' => true]);

        $this->actingAs($this->admin())
            ->delete(route('admin.marketplace.categories.destroy', $category))
            ->assertRedirect();

        $this->assertModelMissing($category);
    }

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $category = MarketplaceCategory::create(['name' => 'In Use', 'slug' => 'in-use', 'is_active' => true]);
        $user = User::factory()->create();
        $vendor = Vendor::create([
            'user_id' => $user->id, 'display_name' => 'V', 'status' => VendorStatus::Active,
            'tier' => VendorTier::Tier1, 'approved_at' => now(),
        ]);
        MarketplaceProduct::create([
            'vendor_id' => $vendor->id, 'category_id' => $category->id,
            'name' => 'P', 'slug' => 'p-'.uniqid(), 'description' => 'x',
            'price_ngn' => 1000, 'status' => ProductStatus::Active,
        ]);

        $this->actingAs($this->admin())
            ->delete(route('admin.marketplace.categories.destroy', $category))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertModelExists($category);
    }

    public function test_non_admin_cannot_delete(): void
    {
        $category = MarketplaceCategory::create(['name' => 'Temp', 'slug' => 'temp', 'is_active' => true]);

        $this->actingAs(User::factory()->create())
            ->delete(route('admin.marketplace.categories.destroy', $category))
            ->assertForbidden();

        $this->assertModelExists($category);
    }
}
