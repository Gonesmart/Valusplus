<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\MarketplaceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin-controlled marketplace categories (MASTER §5). Admin-only; slugs are
 * auto-generated and unique.
 */
class MarketplaceCategoryTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    public function test_admin_can_create_a_category_with_a_unique_slug(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.marketplace.categories.store'), ['name' => 'VPN', 'is_active' => '1'])->assertRedirect();
        $this->actingAs($admin)->post(route('admin.marketplace.categories.store'), ['name' => 'VPN', 'is_active' => '1'])->assertRedirect();

        $slugs = MarketplaceCategory::pluck('slug');
        $this->assertSame(2, $slugs->count());
        $this->assertSame($slugs->unique()->count(), $slugs->count()); // no duplicate slug
    }

    public function test_admin_can_deactivate_a_category(): void
    {
        $category = MarketplaceCategory::create(['name' => 'Gaming', 'slug' => 'gaming', 'is_active' => true]);

        $this->actingAs($this->admin())->put(route('admin.marketplace.categories.update', $category), [
            'name' => 'Gaming', 'is_active' => '0',
        ])->assertRedirect();

        $this->assertFalse($category->fresh()->is_active);
    }

    public function test_categories_are_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::User]))
            ->get(route('admin.marketplace.categories.index'))
            ->assertRedirect(route('dashboard'));
    }
}
