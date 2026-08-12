<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    public function test_ships_empty_and_inactive_by_default(): void
    {
        $announcement = Announcement::current();

        $this->assertNull($announcement->body);
        $this->assertFalse($announcement->is_active);
        $this->assertFalse($announcement->shouldDisplay());
    }

    public function test_admin_can_save_content_buttons_and_toggle(): void
    {
        $this->actingAs($this->admin())->put(route('admin.announcement.update'), [
            'body' => "Scheduled maintenance tonight.\nExpect brief downtime.",
            'button_1_label' => 'Learn more',
            'button_1_url' => 'https://deraauth.com/status',
            'button_2_label' => 'Support',
            'button_2_url' => 'https://deraauth.com/support',
            'is_active' => '1',
        ])->assertRedirect(route('admin.announcement.edit'));

        $announcement = Announcement::current();
        $this->assertSame("Scheduled maintenance tonight.\nExpect brief downtime.", $announcement->body);
        $this->assertSame('Learn more', $announcement->button_1_label);
        $this->assertSame('https://deraauth.com/status', $announcement->button_1_url);
        $this->assertTrue($announcement->is_active);
        $this->assertTrue($announcement->shouldDisplay());
    }

    public function test_saving_bumps_the_version(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.announcement.update'), ['body' => 'First.', 'is_active' => '1']);
        $firstVersion = Announcement::current()->version;

        $this->actingAs($admin)->put(route('admin.announcement.update'), ['body' => 'Second.', 'is_active' => '1']);
        $secondVersion = Announcement::current()->version;

        $this->assertSame($firstVersion + 1, $secondVersion);
    }

    public function test_save_writes_an_audit_log_entry(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('admin.announcement.update'), ['body' => 'Hello.', 'is_active' => '1']);

        $audit = AuditLog::where('action', 'announcement.updated')->first();
        $this->assertNotNull($audit);
        $this->assertSame($admin->id, $audit->user_id);
        $this->assertStringContainsString('active', $audit->subject);
    }

    /**
     * javascript:/data: URLs are the classic XSS vector for a "button link"
     * feature, the button href must only ever be a real http(s) URL.
     */
    public function test_non_http_button_urls_are_rejected(): void
    {
        foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'vbscript:msgbox(1)'] as $unsafe) {
            $this->actingAs($this->admin())->put(route('admin.announcement.update'), [
                'body' => 'Hello.',
                'button_1_label' => 'Click me',
                'button_1_url' => $unsafe,
                'is_active' => '1',
            ])->assertSessionHasErrors('button_1_url');
        }

        $this->assertNull(Announcement::current()->button_1_url);
    }

    public function test_a_label_without_a_url_and_vice_versa_are_rejected(): void
    {
        $this->actingAs($this->admin())->put(route('admin.announcement.update'), [
            'body' => 'Hello.', 'button_1_label' => 'Click me', 'is_active' => '1',
        ])->assertSessionHasErrors('button_1_url');

        $this->actingAs($this->admin())->put(route('admin.announcement.update'), [
            'body' => 'Hello.', 'button_1_url' => 'https://example.com', 'is_active' => '1',
        ])->assertSessionHasErrors('button_1_label');
    }

    /**
     * Body is plain text only, any HTML typed by the admin must render as
     * inert escaped text on the customer popup, never as live markup/script.
     */
    public function test_body_html_is_escaped_not_executed_on_the_popup(): void
    {
        $this->actingAs($this->admin())->put(route('admin.announcement.update'), [
            'body' => '<script>alert(1)</script><img src=x onerror=alert(2)>',
            'is_active' => '1',
        ])->assertRedirect();

        $user = User::factory()->create(['email_verified_at' => now()]);
        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x onerror=alert(2)>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_non_admin_cannot_access_the_announcement_page(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        // A GET to an admin page redirects a non-admin to their dashboard; a write
        // verb still hard-fails with 403.
        $this->actingAs($user)->get(route('admin.announcement.edit'))->assertRedirect(route('dashboard'));
        $this->actingAs($user)->put(route('admin.announcement.update'), ['body' => 'x'])->assertForbidden();
    }
}
