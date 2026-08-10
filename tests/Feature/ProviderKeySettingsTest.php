<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Providers\GetATextProvider;
use App\Services\Providers\SmsPoolProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProviderKeySettingsTest extends TestCase
{
    use RefreshDatabase;

    private const FULL_KEY = 'sk_live_ABCDEF0123456789ABCDEF0123456789';

    private function admin(): \App\Models\User
    {
        return \App\Models\User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    private function baseSettings(array $overrides = []): array
    {
        return array_merge([
            'usd_ngn_rate' => '1400',
            'usd_ngn_buffer_percent' => '2',
            'default_markup_percentage' => '25',
            'site_name' => 'DeraAuth',
        ], $overrides);
    }

    public function test_admin_can_take_the_marketplace_live_from_settings(): void
    {
        $this->actingAs($this->admin())
            ->put(route('admin.settings.update'), $this->baseSettings(['marketplace_enabled' => '1']))
            ->assertRedirect();
        $this->assertSame('1', Setting::get('marketplace_enabled')); // persisted -> hydrates the flag

        // And switching it back off persists too.
        $this->actingAs($this->admin())
            ->put(route('admin.settings.update'), $this->baseSettings(['marketplace_enabled' => '0']))
            ->assertRedirect();
        $this->assertSame('0', Setting::get('marketplace_enabled'));
    }

    public function test_saved_key_is_encrypted_read_back_and_used_provider_first(): void
    {
        $this->actingAs($this->admin())
            ->put(route('admin.settings.update'), $this->baseSettings(['smspool_api_key' => self::FULL_KEY]))
            ->assertRedirect(route('admin.settings.edit'));

        // Stored value is ciphertext, NOT the plaintext key.
        $stored = Setting::query()->where('key', 'smspool_api_key')->value('value');
        $this->assertNotSame(self::FULL_KEY, $stored);
        $this->assertNotEmpty($stored);

        // But it decrypts back to the real key...
        $this->assertSame(self::FULL_KEY, Setting::getSecret('smspool_api_key'));

        // ...and the provider adapter reads it DB-first (no explicit key arg).
        $reflected = (new \ReflectionClass(SmsPoolProvider::class))->getProperty('key');
        $this->assertSame(self::FULL_KEY, $reflected->getValue(new SmsPoolProvider()));

        // The change is audited, who/which/when, never the value.
        $audit = AuditLog::where('action', 'provider_key.updated')->where('subject', 'smspool_api_key')->first();
        $this->assertNotNull($audit);
        $this->assertNotNull($audit->user_id);
    }

    public function test_explicit_key_still_wins_over_stored_key(): void
    {
        Setting::setSecret('getatext_api_key', self::FULL_KEY);

        // A constructor arg (the test seam) must still take precedence.
        $reflected = (new \ReflectionClass(GetATextProvider::class))->getProperty('key');
        $this->assertSame('explicit-key', $reflected->getValue(new GetATextProvider('explicit-key')));
    }

    public function test_blank_submit_keeps_the_existing_key(): void
    {
        Setting::setSecret('smspool_api_key', self::FULL_KEY);

        $this->actingAs($this->admin())
            ->put(route('admin.settings.update'), $this->baseSettings(['smspool_api_key' => '']))
            ->assertRedirect();

        // Still there, a blank field never blanks the key.
        $this->assertSame(self::FULL_KEY, Setting::getSecret('smspool_api_key'));
        // Blank submit is not an audited change.
        $this->assertSame(0, AuditLog::where('action', 'provider_key.updated')->count());
    }

    public function test_full_key_never_appears_in_settings_page_source(): void
    {
        Setting::setSecret('smspool_api_key', self::FULL_KEY);
        Setting::setSecret('getatext_api_key', self::FULL_KEY);

        $html = $this->actingAs($this->admin())->get(route('admin.settings.edit'))->assertOk()->getContent();

        // The real key must be nowhere in the rendered HTML, not in a value,
        // hidden field, placeholder, comment, or data attribute.
        $this->assertStringNotContainsString(self::FULL_KEY, $html);
        // A masked hint (last 3 chars) may appear; the ciphertext must not.
        $this->assertStringContainsString('•••', $html);
        // Inputs render with an empty value.
        $this->assertMatchesRegularExpression('/name="smspool_api_key"[^>]*value=""/', $html);
    }
}
