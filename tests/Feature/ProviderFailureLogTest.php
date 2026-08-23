<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use App\Support\ProviderFailureLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The provider failure log gives the admin the "why" behind a "temporarily
 * unavailable" purchase without SSH. It is stored as a JSON string (never a
 * cached object) and shown, with real supplier names, on the Provider
 * Performance page.
 */
class ProviderFailureLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_record_and_recent_round_trip_newest_first(): void
    {
        ProviderFailureLog::record('daisy', 'MAX_PRICE_EXCEEDED', 'price 1.20 above max 0.80', 'WhatsApp', 'United States');
        ProviderFailureLog::record('getatext', 'NO_NUMBERS', 'no stock', 'WhatsApp', 'United States');

        $recent = ProviderFailureLog::recent();

        $this->assertCount(2, $recent);
        $this->assertSame('getatext', $recent[0]['provider']); // newest first
        $this->assertSame('MAX_PRICE_EXCEEDED', $recent[1]['sentinel']);
    }

    public function test_it_is_stored_as_a_plain_json_string_not_an_object(): void
    {
        ProviderFailureLog::record('hero', 'NO_MONEY', 'balance 0');

        // Guards the database-cache __PHP_Incomplete_Class gotcha: the cached
        // Setting value must be a scalar string, decoded by the log itself.
        $raw = Setting::get('provider_failure_log');
        $this->assertIsString($raw);
        $this->assertIsArray(json_decode($raw, true));
    }

    public function test_it_caps_the_log_length(): void
    {
        for ($i = 0; $i < 40; $i++) {
            ProviderFailureLog::record('daisy', 'NO_NUMBERS', "attempt {$i}");
        }

        $this->assertLessThanOrEqual(30, count(ProviderFailureLog::recent()));
    }

    public function test_admin_page_shows_the_failure_with_the_real_provider_name(): void
    {
        ProviderFailureLog::record('daisy', 'MAX_PRICE_EXCEEDED', 'surge above ceiling', 'WhatsApp', 'United States');

        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->get(route('admin.provider-performance.index'))
            ->assertOk()
            ->assertSee('Recent fulfilment failures')
            ->assertSee('MAX_PRICE_EXCEEDED')
            ->assertSee('WhatsApp')
            ->assertSee(\App\Enums\Provider::adminName('daisy'));
    }

    public function test_admin_can_clear_the_log(): void
    {
        ProviderFailureLog::record('daisy', 'NO_NUMBERS', 'x');
        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);

        $this->actingAs($admin)->post(route('admin.provider-performance.clear-failures'))
            ->assertRedirect();

        $this->assertSame([], ProviderFailureLog::recent());
    }
}
