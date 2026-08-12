<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin oversight of the SMS API: list all reseller keys, issue on a user's
 * behalf (secret shown once), and revoke. Admin-only.
 */
class AdminApiKeysTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    public function test_admin_can_list_keys(): void
    {
        $reseller = User::factory()->create(['email' => 'reseller@example.test']);
        ApiKey::issue($reseller, 'Prod', ApiKey::SCOPES);

        $this->actingAs($this->admin())->get(route('admin.api-clients.index'))
            ->assertOk()->assertSee('reseller@example.test');
    }

    public function test_admin_can_issue_a_key_for_a_user(): void
    {
        $reseller = User::factory()->create(['email' => 'reseller@example.test']);

        $this->actingAs($this->admin())->post(route('admin.api-clients.store'), [
            'email' => 'reseller@example.test',
            'name' => 'Acme production',
            'scopes' => ['sms:read', 'sms:purchase'],
        ])->assertRedirect(route('admin.api-clients.index'))->assertSessionHas('new_api_key');

        $this->assertSame(1, ApiKey::where('user_id', $reseller->id)->count());
    }

    public function test_issuing_for_an_unknown_email_fails_gracefully(): void
    {
        $this->actingAs($this->admin())->post(route('admin.api-clients.store'), [
            'email' => 'nobody@example.test',
            'name' => 'x',
            'scopes' => ['sms:read'],
        ])->assertSessionHas('error');

        $this->assertSame(0, ApiKey::count());
    }

    public function test_admin_can_revoke_a_key(): void
    {
        $reseller = User::factory()->create();
        [$key] = ApiKey::issue($reseller, 'Prod', ApiKey::SCOPES);

        $this->actingAs($this->admin())->delete(route('admin.api-clients.revoke', $key))->assertRedirect();

        $this->assertNotNull($key->fresh()->revoked_at);
    }

    public function test_api_clients_page_is_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => UserRole::User]))
            ->get(route('admin.api-clients.index'))->assertRedirect(route('dashboard'));
    }
}
