<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The admin "Sync now" button records intent and spawns the catalogue sync in
 * the background (the real work + its assertions live in CatalogSyncCommandTest,
 * since a large sync can't run inside the web request). Here we prove the
 * endpoint is admin-only, validates the provider, and flags a "running" status.
 * The detached spawn is skipped under tests, so no provider is ever hit.
 */
class AdminServiceSyncTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    public function test_admin_triggering_sync_records_running_status_and_flashes(): void
    {
        Http::preventStrayRequests();

        $response = $this->actingAs($this->admin())
            ->post(route('admin.services.sync'), ['provider' => 'daisy']);

        $response->assertRedirect(route('admin.services.index'));
        $response->assertSessionHas('status');

        $status = json_decode((string) Setting::get('catalog_sync_status'), true);
        $this->assertSame('running', $status['state']);
    }

    public function test_sync_rejects_an_unknown_provider(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.services.sync'), ['provider' => 'not-a-provider'])
            ->assertSessionHasErrors('provider');
    }

    public function test_sync_is_admin_only(): void
    {
        Http::preventStrayRequests();

        $customer = User::factory()->create(['role' => UserRole::User, 'email_verified_at' => now()]);

        $this->actingAs($customer)
            ->post(route('admin.services.sync'), ['provider' => 'daisy'])
            ->assertForbidden();
    }
}
