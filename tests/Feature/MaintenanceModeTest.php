<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * App-level maintenance mode (admin-toggleable `maintenance_mode` Setting,
 * enforced by CheckMaintenanceMode). While ON, customers get the 503
 * maintenance page, but admins, the auth routes, and the health check must
 * still pass so the site stays recoverable.
 */
class MaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    private function enableMaintenance(): void
    {
        Setting::set('maintenance_mode', '1');
    }

    public function test_off_by_default_guests_reach_the_site(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_guest_gets_503_maintenance_page_when_on(): void
    {
        $this->enableMaintenance();

        $this->get('/')
            ->assertStatus(503)
            ->assertSee("We'll be right back", false);
    }

    public function test_login_is_walled_off_for_the_public_when_on(): void
    {
        $this->enableMaintenance();

        // The whole site is walled, including login, for anyone without the
        // secret unlock link.
        $this->get('/login')->assertStatus(503);
    }

    public function test_unlock_link_sets_a_bypass_cookie_and_redirects_to_login(): void
    {
        $this->enableMaintenance();
        Setting::set('maintenance_bypass_token', 'secret-token-123');

        // The unlock link drops the bypass cookie and reloads clean login.
        $this->get('/login?unlock=secret-token-123')
            ->assertRedirect(route('login'))
            ->assertCookie('maint_bypass', 'secret-token-123', encrypted: false);
    }

    public function test_a_valid_bypass_cookie_lets_login_through(): void
    {
        $this->enableMaintenance();
        Setting::set('maintenance_bypass_token', 'secret-token-123');

        $this->withUnencryptedCookie('maint_bypass', 'secret-token-123')
            ->get('/login')->assertOk();
    }

    public function test_a_wrong_unlock_token_stays_walled(): void
    {
        $this->enableMaintenance();
        Setting::set('maintenance_bypass_token', 'secret-token-123');

        $this->get('/login?unlock=wrong')->assertStatus(503);
    }

    public function test_admin_bypasses_maintenance(): void
    {
        $this->enableMaintenance();
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        // The admin panel and normal pages both stay open for an admin.
        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk();
    }

    public function test_customer_is_blocked_when_on(): void
    {
        $this->enableMaintenance();
        $customer = User::factory()->create(['role' => UserRole::User, 'email_verified_at' => now()]);

        $this->actingAs($customer)->get('/dashboard')->assertStatus(503);
    }

    public function test_health_check_stays_up_when_on(): void
    {
        $this->enableMaintenance();

        $this->get('/up')->assertOk();
    }
}
