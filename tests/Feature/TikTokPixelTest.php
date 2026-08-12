<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TikTok Pixel: admin-editable Pixel ID that renders the pixel on customer-facing
 * pages only when set. The admin field accepts either the bare ID or the whole
 * pixel snippet (the ID is extracted).
 */
class TikTokPixelTest extends TestCase
{
    use RefreshDatabase;

    public function test_pixel_renders_on_a_public_page_when_the_id_is_set(): void
    {
        Setting::set('tiktok_pixel_id', 'ABC123DEF456');

        $this->get('/faq')
            ->assertOk()
            ->assertSee('TikTok Pixel Code Start', false)
            ->assertSee("ttq.load('ABC123DEF456')", false);
    }

    public function test_no_pixel_when_id_is_unset(): void
    {
        $this->get('/faq')->assertOk()->assertDontSee('TikTok Pixel Code Start', false);
    }

    public function test_pixel_is_on_the_homepage(): void
    {
        Setting::set('tiktok_pixel_id', 'HOMEPIXEL01');

        $this->get('/')->assertOk()->assertSee("ttq.load('HOMEPIXEL01')", false);
    }

    public function test_registration_fires_complete_registration_event(): void
    {
        Setting::set('tiktok_pixel_id', 'REGPIXEL01');

        $this->followingRedirects()->post(route('register'), [
            'name' => 'New User',
            'email' => 'new-user@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertOk()
            // Fired with a shared event_id so the browser + Events API events dedup.
            ->assertSee("ttq.track('CompleteRegistration', {}, { event_id:", false);
    }

    public function test_admin_can_save_pixel_id_from_a_pasted_snippet(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $snippet = "<script>!function(w,d,t){/* ... */ ttq.load('D9U4U1BC77U9J4MAMM3G'); ttq.page();}(window,document,'ttq');</script>";

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'usd_ngn_rate' => 1500,
            'usd_ngn_buffer_percent' => 0,
            'default_markup_percentage' => 10,
            'site_name' => 'Valusplus',
            'tiktok_pixel_id' => $snippet,
        ])->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('D9U4U1BC77U9J4MAMM3G', Setting::get('tiktok_pixel_id'));
    }

    public function test_admin_can_clear_the_pixel_id(): void
    {
        Setting::set('tiktok_pixel_id', 'ABC123');
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'usd_ngn_rate' => 1500,
            'usd_ngn_buffer_percent' => 0,
            'default_markup_percentage' => 10,
            'site_name' => 'Valusplus',
            'tiktok_pixel_id' => '',
        ])->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('', (string) Setting::get('tiktok_pixel_id'));
    }
}
