<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Account deletion is request-and-approve: a customer submits a
 * password-confirmed request (the account stays usable), and an admin approves
 * it, which de-identifies + disables the account while keeping the financial
 * ledger intact.
 */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    public function test_user_can_request_deletion_without_the_account_being_removed(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret-pass'), 'balance' => 0]);

        $this->actingAs($user)->post(route('account.deletion.request'), ['password' => 'secret-pass'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $fresh = $user->fresh();
        // Request recorded, but the account is untouched and still usable.
        $this->assertNotNull($fresh->deletion_requested_at);
        $this->assertSame(UserStatus::Active, $fresh->status);
        $this->assertNotSame('Deleted account', $fresh->name);
        $this->assertAuthenticated();
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret-pass'), 'balance' => 0]);

        $this->actingAs($user)->post(route('account.deletion.request'), ['password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->assertNull($user->fresh()->deletion_requested_at);
    }

    public function test_admin_cannot_request_self_deletion(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin, 'password' => Hash::make('secret-pass'), 'balance' => 0,
        ]);

        $this->actingAs($admin)->post(route('account.deletion.request'), ['password' => 'secret-pass'])
            ->assertSessionHas('error');

        $this->assertNull($admin->fresh()->deletion_requested_at);
    }

    public function test_user_can_cancel_their_own_request(): void
    {
        $user = User::factory()->create(['balance' => 0]);
        $user->forceFill(['deletion_requested_at' => now()])->save();

        $this->actingAs($user)->delete(route('account.deletion.cancel'))->assertRedirect();

        $this->assertNull($user->fresh()->deletion_requested_at);
    }

    public function test_admin_approval_de_identifies_and_bans_and_clears_the_request(): void
    {
        $user = User::factory()->create(['name' => 'Real Name', 'balance' => 0]);
        $user->forceFill(['deletion_requested_at' => now()])->save();

        $this->actingAs($this->admin())->post(route('admin.users.approve-deletion', $user))
            ->assertRedirect()
            ->assertSessionHas('status');

        $fresh = $user->fresh();
        $this->assertSame(UserStatus::Banned, $fresh->status);
        $this->assertSame('Deleted account', $fresh->name);
        $this->assertStringStartsWith('deleted_'.$user->id.'@', $fresh->email);
        $this->assertNull($fresh->deletion_requested_at);
    }

    public function test_approval_is_blocked_while_the_wallet_holds_money(): void
    {
        $user = User::factory()->create(['name' => 'Real Name', 'balance' => 5]);
        $user->forceFill(['deletion_requested_at' => now()])->save();

        $this->actingAs($this->admin())->post(route('admin.users.approve-deletion', $user))
            ->assertSessionHas('error');

        $fresh = $user->fresh();
        $this->assertSame(UserStatus::Active, $fresh->status);
        $this->assertNotSame('Deleted account', $fresh->name);
        // Request stays open so the admin can act after zeroing the balance.
        $this->assertNotNull($fresh->deletion_requested_at);
    }

    public function test_admin_can_dismiss_a_request(): void
    {
        $user = User::factory()->create(['name' => 'Real Name', 'balance' => 0]);
        $user->forceFill(['deletion_requested_at' => now()])->save();

        $this->actingAs($this->admin())->post(route('admin.users.dismiss-deletion', $user))
            ->assertRedirect();

        $fresh = $user->fresh();
        $this->assertNull($fresh->deletion_requested_at);
        $this->assertNotSame('Deleted account', $fresh->name); // not deleted, just dismissed
    }

    public function test_deletion_request_actions_require_admin(): void
    {
        $user = User::factory()->create(['balance' => 0]);
        $user->forceFill(['deletion_requested_at' => now()])->save();
        $intruder = User::factory()->create(['role' => UserRole::User]);

        $this->actingAs($intruder)->post(route('admin.users.approve-deletion', $user))->assertForbidden();
        $this->assertNotSame('Deleted account', $user->fresh()->name);
    }
}
