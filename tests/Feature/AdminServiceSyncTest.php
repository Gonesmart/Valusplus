<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The admin "Sync now" button runs the same providers:sync command the CLI
 * uses. New services import inactive; the endpoint is admin-only and validates
 * the provider key. Uses Http::fake so a test never touches a real provider.
 */
class AdminServiceSyncTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    public function test_admin_can_sync_a_provider_catalogue_from_the_panel(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(json_encode([
                'ds' => ['cost' => 0.45, 'count' => 120, 'multi' => 1],
            ])),
        ]);

        $response = $this->actingAs($this->admin())
            ->post(route('admin.services.sync'), ['provider' => 'daisy']);

        $response->assertRedirect(route('admin.services.index'));
        $response->assertSessionHas('status');

        $service = Service::where('provider', 'daisy')->sole();
        $this->assertFalse($service->is_active, 'Synced services must import inactive for review.');
    }

    public function test_sync_flashes_an_error_when_the_provider_rejects_the_key(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response('BAD_KEY'),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.services.sync'), ['provider' => 'daisy'])
            ->assertRedirect(route('admin.services.index'))
            ->assertSessionHas('error');

        $this->assertSame(0, Service::where('provider', 'daisy')->count());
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
