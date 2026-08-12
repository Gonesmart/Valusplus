<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Frictionless signup: a public user registers and is immediately logged in and
 * usable, no email-verification link/step, nothing blocking on a sent email.
 * Also locks the public-safety scoping: a fresh customer is a normal user who
 * cannot reach admin or another user's data.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $email = 'newuser@example.com')
    {
        return $this->post('/register', [
            'name' => 'New User',
            'email' => $email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);
    }

    public function test_registration_logs_in_immediately_without_verification(): void
    {
        // No mail transport is exercised; registration must not block on email.
        $response = $this->register();

        $this->assertAuthenticated();                       // logged straight in
        $response->assertRedirect(route('dashboard'));      // NOT verification.notice

        $user = User::where('email', 'newuser@example.com')->firstOrFail();
        $this->assertSame(UserRole::User, $user->role);     // normal customer
        $this->assertSame('0.0000', (string) $user->balance); // zero balance
    }

    public function test_freshly_registered_user_can_reach_the_app_with_no_verification_gate(): void
    {
        $this->register();

        // A protected route loads directly, no redirect to any verify-email page.
        $this->get(route('orders.index'))->assertOk();
        $this->get(route('wallet.index'))->assertOk();
    }

    public function test_verification_routes_no_longer_exist(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('verification.notice'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('verification.verify'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('verification.send'));
    }

    public function test_public_customer_cannot_reach_admin(): void
    {
        $this->register();
        $this->get('/admin')->assertRedirect(route('dashboard'));
    }

    public function test_customer_cannot_view_another_users_order(): void
    {
        $service = Service::create(['name' => 'WhatsApp', 'provider' => 'smspool', 'provider_service_code' => 'wa']);
        $country = Country::create(['name' => 'United States', 'iso_code' => 'US', 'provider' => 'smspool', 'provider_country_code' => '1']);

        $victim = User::factory()->create(['role' => UserRole::User]);
        $order = $victim->orders()->create([
            'provider' => 'smspool', 'provider_order_id' => 'X1',
            'service_id' => $service->id, 'country_id' => $country->id,
            'phone_number' => '+15550000000', 'cost' => 0.35, 'user_price' => 0.4375,
            'profit' => 0.0875, 'status' => OrderStatus::Completed, 'code' => '123456',
        ]);

        $attacker = User::factory()->create(['role' => UserRole::User]);
        $this->actingAs($attacker)->get(route('orders.show', $order))->assertForbidden();
        $this->actingAs($attacker)->get(route('orders.status', $order))->assertForbidden();
    }
}
