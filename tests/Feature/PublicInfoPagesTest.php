<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * FAQ / Terms / Anti-Fraud Policy are public info pages linked from the footer.
 * Support and community links are admin-editable settings that win over the
 * .env fallback and are read everywhere via config('support.*').
 */
class PublicInfoPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_info_pages_render(): void
    {
        $this->get(route('faq'))->assertOk()->assertSee('Frequently asked questions');
        $this->get(route('terms'))->assertOk()->assertSee('Terms of Service');
        $this->get(route('policy'))->assertOk()->assertSee('Anti-Fraud Policy');
        $this->get(route('contact'))->assertOk()->assertSee('Contact us');
    }

    public function test_homepage_includes_the_faq_section(): void
    {
        $this->get('/')->assertOk()->assertSee('Frequently asked questions')->assertSee('id="faq"', false);
    }

    public function test_footer_drops_whatsapp_and_links_the_policy(): void
    {
        $html = $this->get(route('faq'))->getContent();

        $this->assertStringContainsString(route('policy'), $html);
        $this->assertStringContainsString(route('terms'), $html);
        $this->assertStringNotContainsString('WhatsApp', $html);
    }

    public function test_admin_can_edit_support_and_community_links(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'usd_ngn_rate' => 1400,
            'usd_ngn_buffer_percent' => 2,
            'default_markup_percentage' => 10,
            'site_name' => 'Valusplus',
            'support_telegram_url' => 'https://t.me/valusplussupport',
            'support_community_url' => 'https://t.me/valusplus',
        ])->assertRedirect(route('admin.settings.edit'));

        // Persisted as plain settings; AppServiceProvider hydrates config from
        // these on the next request (one boot per request in production).
        $this->assertSame('https://t.me/valusplussupport', Setting::get('support_telegram_url'));
        $this->assertSame('https://t.me/valusplus', Setting::get('support_community_url'));
    }

    public function test_community_link_renders_in_the_footer_when_configured(): void
    {
        config(['support.community' => 'https://t.me/valusplus']);

        $this->get(route('faq'))->assertSee('https://t.me/valusplus', false);
    }

    public function test_support_url_validation_rejects_a_non_url(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'usd_ngn_rate' => 1400,
            'usd_ngn_buffer_percent' => 2,
            'default_markup_percentage' => 10,
            'site_name' => 'Valusplus',
            'support_telegram_url' => 'not a url',
        ])->assertSessionHasErrors('support_telegram_url');
    }
}
