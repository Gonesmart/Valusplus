<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Password reset via Laravel's built-in broker (no hand-rolled tokens). The
 * central invariant: the POST send-link response — body, redirect target,
 * AND rate-limit behavior — must never differ based on whether the
 * submitted email has an account. Only response TIMING differs (mail is
 * sent synchronously only for a real user); that's an accepted, out-of-
 * scope side-channel, not something these tests try to close.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_reset_routes_exist(): void
    {
        $this->assertTrue(Route::has('password.request'));
        $this->assertTrue(Route::has('password.email'));
        $this->assertTrue(Route::has('password.reset'));
        $this->assertTrue(Route::has('password.update'));
    }

    public function test_forgot_password_link_present_on_login_page(): void
    {
        $this->get(route('login'))->assertSee(route('password.request'), false);
    }

    public function test_reset_link_is_sent_for_existing_user(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'real@example.com']);

        $this->post(route('password.email'), ['email' => 'real@example.com'])
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_generic_response_for_unknown_email_sends_no_mail(): void
    {
        Notification::fake();

        $this->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertNothingSent();
    }

    public function test_response_is_identical_for_known_and_unknown_email(): void
    {
        Notification::fake();

        User::factory()->create(['email' => 'real2@example.com']);

        $known = $this->post(route('password.email'), ['email' => 'real2@example.com']);
        $knownStatus = session('status');

        $unknown = $this->post(route('password.email'), ['email' => 'ghost2@example.com']);
        $unknownStatus = session('status');

        $this->assertNotNull($knownStatus);
        $this->assertSame($knownStatus, $unknownStatus);
        $this->assertSame(
            $known->baseResponse->headers->get('Location'),
            $unknown->baseResponse->headers->get('Location'),
        );
    }

    public function test_valid_token_resets_password_and_user_can_login(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-me@example.com',
            'password' => Hash::make('old-password123'),
        ]);

        $token = Password::broker()->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'reset-me@example.com',
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ])->assertRedirect(route('login'));

        $this->post(route('login'), [
            'email' => 'reset-me@example.com',
            'password' => 'new-password123',
        ]);

        $this->assertAuthenticated();
    }

    public function test_expired_token_is_refused(): void
    {
        $user = User::factory()->create([
            'email' => 'expire-me@example.com',
            'password' => Hash::make('old-password123'),
        ]);

        $token = Password::broker()->createToken($user);

        // config/auth.php: passwords.users.expire is 60 minutes.
        $this->travel(61)->minutes();

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'expire-me@example.com',
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ])->assertSessionHasErrors('email');

        $this->travelBack();

        // Proving the OLD password still works doesn't prove the new one
        // wasn't set too — check the new password is rejected as well.
        $this->post(route('login'), [
            'email' => 'expire-me@example.com',
            'password' => 'new-password123',
        ]);
        $this->assertGuest();

        $this->post(route('login'), [
            'email' => 'expire-me@example.com',
            'password' => 'old-password123',
        ]);

        $this->assertAuthenticated();
    }

    public function test_tampered_token_is_refused(): void
    {
        $user = User::factory()->create([
            'email' => 'tamper-me@example.com',
            'password' => Hash::make('old-password123'),
        ]);

        $token = Password::broker()->createToken($user);
        $tampered = substr($token, 0, -1).(str_ends_with($token, 'a') ? 'b' : 'a');

        $this->post(route('password.update'), [
            'token' => $tampered,
            'email' => 'tamper-me@example.com',
            'password' => 'new-password123',
            'password_confirmation' => 'new-password123',
        ])->assertSessionHasErrors('email');

        // Proving the OLD password still works doesn't prove the new one
        // wasn't set too — check the new password is rejected as well.
        $this->post(route('login'), [
            'email' => 'tamper-me@example.com',
            'password' => 'new-password123',
        ]);
        $this->assertGuest();

        $this->post(route('login'), [
            'email' => 'tamper-me@example.com',
            'password' => 'old-password123',
        ]);

        $this->assertAuthenticated();
    }

    public function test_rate_limit_engages_per_email_for_a_known_address(): void
    {
        Notification::fake();

        $user = User::factory()->create(['email' => 'limited@example.com']);

        // config/auth.php: passwords.users.throttle is 60s — the BROKER
        // itself refuses to resend within that window (RESET_THROTTLED,
        // silently discarded by the controller). Advance past it between
        // each request so this test exercises OUR 5/hour limiter, not a
        // collision with the broker's own throttle.
        for ($i = 0; $i < 5; $i++) {
            $this->travel(61)->seconds();

            $this->post(route('password.email'), ['email' => 'limited@example.com'])
                ->assertSessionHasNoErrors();
        }

        // 6th request in the same hour trips the 5/hour-per-email limit.
        $this->post(route('password.email'), ['email' => 'limited@example.com'])
            ->assertSessionHasErrors('email');

        Notification::assertSentToTimes($user, ResetPassword::class, 5);
    }

    /**
     * The per-email limiter is keyed on the raw submitted address, not on a
     * resolved User — this proves it engages after the same 5 attempts for
     * an address with NO account, so the limiter's own behavior can't be
     * used to distinguish a real email from a fake one.
     */
    public function test_rate_limit_engages_identically_for_an_unknown_email(): void
    {
        Notification::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.email'), ['email' => 'ghost-limited@example.com'])
                ->assertSessionHasNoErrors();
        }

        $this->post(route('password.email'), ['email' => 'ghost-limited@example.com'])
            ->assertSessionHasErrors('email');

        Notification::assertNothingSent();
    }

    public function test_ip_rate_limit_engages_across_different_emails(): void
    {
        Notification::fake();

        for ($i = 0; $i < 10; $i++) {
            $this->post(route('password.email'), ['email' => "ip-test-{$i}@example.com"])
                ->assertSessionHasNoErrors();
        }

        // 11th distinct email from the same IP in the same hour trips the
        // 10/hour-per-IP limit, even though no single email hit 5 yet.
        $this->post(route('password.email'), ['email' => 'ip-test-overflow@example.com'])
            ->assertSessionHasErrors('email');
    }
}
