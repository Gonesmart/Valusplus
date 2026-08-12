<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin can permanently delete a reseller's API key (distinct from revoke, which
 * keeps the row). Non-admins cannot.
 */
class AdminApiKeyDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function key(): ApiKey
    {
        $owner = User::factory()->create();
        [$key] = ApiKey::issue($owner, 'Test key', ApiKey::SCOPES);

        return $key;
    }

    public function test_admin_can_delete_an_api_key(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
        $key = $this->key();

        $this->actingAs($admin)
            ->delete(route('admin.api-clients.delete', $key))
            ->assertRedirect(route('admin.api-clients.index'));

        $this->assertModelMissing($key);
    }

    public function test_admin_can_delete_a_revoked_key(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
        $key = $this->key();
        $key->update(['revoked_at' => now()]);

        $this->actingAs($admin)->delete(route('admin.api-clients.delete', $key))->assertRedirect();

        $this->assertModelMissing($key);
    }

    public function test_non_admin_cannot_delete_a_key(): void
    {
        $key = $this->key();

        $this->actingAs(User::factory()->create())
            ->delete(route('admin.api-clients.delete', $key))
            ->assertForbidden();

        $this->assertModelExists($key);
    }
}
