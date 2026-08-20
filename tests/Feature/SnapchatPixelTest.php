<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Snapchat Pixel: admin-editable Pixel ID, rendered on customer-facing pages.
 * Ships installed (falls back to the configured default ID); the admin can
 * change it or clear it to disable.
 */
class SnapchatPixelTest extends TestCase
{
    use RefreshDatabase;

    public function test_pixel_renders_by_default_with_the_installed_id(): void
    {
        $this->get('/faq')
            ->assertOk()
            ->assertSee('Snap Pixel Code', false)
            ->assertSee("snaptr('init', '".config('services.snapchat.pixel_id')."'", false)
            ->assertSee("snaptr('track', 'PAGE_VIEW')", false);
    }

    public function test_admin_can_change_the_pixel_id(): void
    {
        Setting::set('snapchat_pixel_id', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee');

        $this->get('/faq')->assertOk()
            ->assertSee("snaptr('init', 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'", false);
    }

    public function test_blank_id_disables_the_pixel(): void
    {
        Setting::set('snapchat_pixel_id', '');

        $this->get('/faq')->assertOk()->assertDontSee('Snap Pixel Code', false);
    }

    public function test_admin_can_save_pixel_id_from_a_pasted_snippet(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $snippet = "<script>snaptr('init', '11112222-3333-4444-5555-666677778888', { user_email: '' }); snaptr('track', 'PAGE_VIEW');</script>";

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'usd_ngn_rate' => 1500,
            'usd_ngn_buffer_percent' => 0,
            'default_markup_percentage' => 10,
            'site_name' => 'Valusplus',
            'snapchat_pixel_id' => $snippet,
        ])->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('11112222-3333-4444-5555-666677778888', Setting::get('snapchat_pixel_id'));
    }

    public function test_purchase_event_renders_when_flashed(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->withSession([
                'snapchat_track' => 'PURCHASE',
                'snapchat_price' => 5000.0,
                'snapchat_currency' => 'NGN',
                'snapchat_transaction_id' => 'REF-XYZ',
            ])
            ->get(route('wallet.index'))
            ->assertOk()
            ->assertSee("snaptr('track', 'PURCHASE'", false)
            ->assertSee("'price': 5000", false)
            ->assertSee('"REF-XYZ"', false);
    }

    public function test_no_purchase_event_on_a_normal_page_load(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->get(route('wallet.index'))
            ->assertOk()
            ->assertDontSee("snaptr('track', 'PURCHASE'", false);
    }

    public function test_invalid_pixel_id_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'usd_ngn_rate' => 1500,
            'usd_ngn_buffer_percent' => 0,
            'default_markup_percentage' => 10,
            'site_name' => 'Valusplus',
            'snapchat_pixel_id' => "bad'id\"<script>",
        ])->assertSessionHasErrors('snapchat_pixel_id');
    }
}
