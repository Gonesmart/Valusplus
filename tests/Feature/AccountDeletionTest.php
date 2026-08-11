<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Self-service account deletion: password-confirmed, de-identifies + disables
 * the account (financial records stay intact), and protects the customer's
 * wallet balance and the admin panel.
 */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret-pass'), 'balance' => 0]);

        $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'secret-pass'])
            ->assertRedirect('/');

        $fresh = $user->fresh();
        $this->assertSame(UserStatus::Banned, $fresh->status);
        $this->assertSame('Deleted account', $fresh->name);
        $this->assertStringStartsWith('deleted_'.$user->id.'@', $fresh->email);
        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret-pass'), 'balance' => 0]);

        $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->assertNotSame('Deleted account', $user->fresh()->name);
    }

    public function test_positive_balance_blocks_deletion(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret-pass'), 'balance' => 5]);

        $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'secret-pass'])
            ->assertSessionHas('error');

        $this->assertNotSame('Deleted account', $user->fresh()->name);
    }

    public function test_admin_cannot_self_delete(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin, 'password' => Hash::make('secret-pass'), 'balance' => 0,
        ]);

        $this->actingAs($admin)->delete(route('account.destroy'), ['password' => 'secret-pass'])
            ->assertSessionHas('error');

        $this->assertNotSame('Deleted account', $admin->fresh()->name);
    }
}
