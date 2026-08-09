<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_the_password_page(): void
    {
        $this->get(route('account.password.edit'))->assertRedirect(route('login'));
    }

    public function test_customer_can_change_their_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('old-password')]);

        $response = $this->actingAs($user)->put(route('account.password.update'), [
            'current_password' => 'old-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ]);

        $response->assertRedirect(route('account.password.edit'));
        $response->assertSessionHas('status');
        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_admin_can_change_their_password(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'password' => Hash::make('admin-old')]);

        $this->actingAs($admin)->get(route('account.password.edit'))->assertOk();

        $this->actingAs($admin)->put(route('account.password.update'), [
            'current_password' => 'admin-old',
            'password' => 'admin-new-456',
            'password_confirmation' => 'admin-new-456',
        ])->assertRedirect(route('account.password.edit'));

        $this->assertTrue(Hash::check('admin-new-456', $admin->fresh()->password));
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => Hash::make('old-password')]);

        $this->actingAs($user)->put(route('account.password.update'), [
            'current_password' => 'not-the-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_new_password_must_be_confirmed(): void
    {
        $user = User::factory()->create(['password' => Hash::make('old-password')]);

        $this->actingAs($user)->put(route('account.password.update'), [
            'current_password' => 'old-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'different-123',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }
}
