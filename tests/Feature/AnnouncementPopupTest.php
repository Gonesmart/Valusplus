<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnnouncementPopupTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        // Fixed, provider-free name + email: a random factory name (e.g.
        // "Daisy Kihn") renders in the topbar and would trip the masking
        // assertions on the shared provider substring, not a real leak.
        return User::factory()->create(['name' => 'Test Customer', 'email' => 'customer@example.test', 'email_verified_at' => now()]);
    }

    public function test_inactive_announcement_never_renders(): void
    {
        Announcement::current()->update(['body' => 'Hi there.', 'is_active' => false]);

        $html = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-announcement-popup', $html);
    }

    public function test_active_but_empty_announcement_never_renders(): void
    {
        Announcement::current()->update(['body' => '', 'is_active' => true]);

        $html = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-announcement-popup', $html);
    }

    public function test_active_announcement_with_content_renders(): void
    {
        Announcement::current()->update(['body' => 'Hi there.', 'is_active' => true]);

        $html = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('data-announcement-popup', $html);
        $this->assertStringContainsString('Hi there.', $html);
    }

    /** Masking audit: the popup is a new customer-facing surface, must never leak a real provider name. */
    public function test_announcement_popup_never_leaks_a_real_provider_name(): void
    {
        Announcement::current()->update([
            'body' => 'Big news, new numbers available today!',
            'button_1_label' => 'See details',
            'button_1_url' => 'https://deraauth.com/news',
            'is_active' => true,
        ]);

        $html = strtolower($this->actingAs($this->user())->get(route('dashboard'))->assertOk()->getContent());

        foreach (['smspool', 'getatext', 'daisy', 'hero', 'daisysms', 'hero-sms'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, "Announcement popup leaked [{$needle}].");
        }
    }

    public function test_dismissing_hides_it_for_the_rest_of_the_session(): void
    {
        Announcement::current()->update(['body' => 'Hi there.', 'is_active' => true]);
        $user = $this->user();

        $this->actingAs($user)->post(route('announcement.dismiss'))->assertOk();

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-announcement-popup', $html);
    }

    /**
     * Editing content bumps the version, a session that dismissed the OLD
     * version must see the new one, not stay silently suppressed forever.
     */
    public function test_editing_content_re_shows_it_to_a_session_that_already_dismissed(): void
    {
        Announcement::current()->update(['body' => 'Old message.', 'is_active' => true]);
        $user = $this->user();

        $this->actingAs($user)->post(route('announcement.dismiss'))->assertOk();

        $announcement = Announcement::current();
        $announcement->body = 'New message.';
        $announcement->version++;
        $announcement->save();

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('data-announcement-popup', $html);
        $this->assertStringContainsString('New message.', $html);
    }

    public function test_consent_required_popup_has_no_close_button_and_shows_the_consent_box(): void
    {
        Announcement::current()->update([
            'body' => 'You must accept the new terms.',
            'is_active' => true,
            'require_consent' => true,
            'consent_text' => 'I accept the updated terms.',
        ]);

        $html = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('data-require-consent="1"', $html);
        $this->assertStringContainsString('data-announcement-consent', $html);
        $this->assertStringContainsString('I accept the updated terms.', $html);
        // No X close button when consent is required.
        $this->assertStringNotContainsString('aria-label="Dismiss"', $html);
    }

    public function test_consent_off_popup_keeps_its_close_button(): void
    {
        Announcement::current()->update([
            'body' => 'Just an FYI.',
            'is_active' => true,
            'require_consent' => false,
        ]);

        $html = $this->actingAs($this->user())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-require-consent', $html);
        $this->assertStringContainsString('aria-label="Dismiss"', $html);
    }

    public function test_admin_can_enable_consent_gate(): void
    {
        $admin = User::factory()->create(['role' => \App\Enums\UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->put(route('admin.announcement.update'), [
            'body' => 'Policy update.',
            'is_active' => '1',
            'require_consent' => '1',
            'consent_text' => 'I understand.',
        ])->assertRedirect();

        $a = Announcement::current();
        $this->assertTrue($a->require_consent);
        $this->assertSame('I understand.', $a->consent_text);
    }

    public function test_dismiss_requires_authentication(): void
    {
        $this->post(route('announcement.dismiss'))->assertRedirect(route('login'));
    }
}
