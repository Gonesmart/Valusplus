<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Mirrors ProviderKeySettingsTest.php's exact pattern, extended to the 5
 * payment-gateway keys (TransactPay + NOWPayments), same masked/
 * encrypted/audited mechanism, not a parallel one.
 */
class PaymentGatewayKeySettingsTest extends TestCase
{
    use RefreshDatabase;

    private const FULL_KEY = 'pgw_live_ABCDEF0123456789ABCDEF0123456789';

    /** @var string[] */
    private const GATEWAY_KEYS = [
        'transactpay_public_key',
        'transactpay_secret_key',
        'transactpay_encryption_key',
        'nowpayments_api_key',
        'nowpayments_ipn_secret',
    ];

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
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

    public function test_each_gateway_key_is_saved_encrypted_read_back_and_audited(): void
    {
        foreach (self::GATEWAY_KEYS as $key) {
            $this->actingAs($this->admin())
                ->put(route('admin.settings.update'), $this->baseSettings([$key => self::FULL_KEY]))
                ->assertRedirect(route('admin.settings.edit'));

            // Stored value is ciphertext, NOT the plaintext key.
            $stored = Setting::query()->where('key', $key)->value('value');
            $this->assertNotSame(self::FULL_KEY, $stored);
            $this->assertNotEmpty($stored);

            // But it decrypts back to the real key.
            $this->assertSame(self::FULL_KEY, Setting::getSecret($key));

            // The change is audited, who/which/when, never the value.
            $audit = AuditLog::where('action', 'provider_key.updated')->where('subject', $key)->first();
            $this->assertNotNull($audit, "No audit row for {$key}.");
            $this->assertNotNull($audit->user_id);
        }
    }

    public function test_blank_submit_keeps_the_existing_key(): void
    {
        Setting::setSecret('transactpay_secret_key', self::FULL_KEY);

        $this->actingAs($this->admin())
            ->put(route('admin.settings.update'), $this->baseSettings(['transactpay_secret_key' => '']))
            ->assertRedirect();

        // Still there, a blank field never blanks the key.
        $this->assertSame(self::FULL_KEY, Setting::getSecret('transactpay_secret_key'));
        // Blank submit is not an audited change.
        $this->assertSame(0, AuditLog::where('action', 'provider_key.updated')->count());
    }

    public function test_full_key_never_appears_in_settings_page_source(): void
    {
        foreach (self::GATEWAY_KEYS as $key) {
            Setting::setSecret($key, self::FULL_KEY);
        }

        $html = $this->actingAs($this->admin())->get(route('admin.settings.edit'))->assertOk()->getContent();

        // The real key must be nowhere in the rendered HTML, not in a value,
        // hidden field, placeholder, comment, or data attribute.
        $this->assertStringNotContainsString(self::FULL_KEY, $html);
        // A masked hint (last 3 chars) may appear; the ciphertext must not.
        $this->assertStringContainsString('•••', $html);

        foreach (self::GATEWAY_KEYS as $key) {
            $this->assertMatchesRegularExpression('/name="'.$key.'"[^>]*value=""/', $html);
        }
    }

    public function test_non_admin_cannot_access_settings_or_test_connection(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        // A GET to an admin page redirects a non-admin to their dashboard; write
        // verbs still hard-fail with 403.
        $this->actingAs($user)->get(route('admin.settings.edit'))->assertRedirect(route('dashboard'));
        $this->actingAs($user)->put(route('admin.settings.update'), $this->baseSettings())->assertForbidden();
        $this->actingAs($user)->post(route('admin.settings.test-connection.transactpay'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.settings.test-connection.nowpayments'))->assertForbidden();
    }

    public function test_transactpay_test_connection_reports_success(): void
    {
        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/verify' => Http::response(
                ['error' => ['code' => 404, 'message' => 'Not Found']],
                404,
            ),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.settings.test-connection.transactpay'))
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('status');
    }

    public function test_transactpay_test_connection_reports_failure(): void
    {
        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/verify' => Http::response(
                ['status' => 'failed', 'statusCode' => '401', 'message' => 'Invalid SECRET key. Please check and try again'],
                401,
            ),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.settings.test-connection.transactpay'))
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('error');
    }

    public function test_nowpayments_test_connection_reports_success(): void
    {
        Setting::setSecret('nowpayments_api_key', self::FULL_KEY);

        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['usdttrc20' => ['amount' => 0, 'pendingAmount' => 0]]),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.settings.test-connection.nowpayments'))
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('status', 'NOWPayments: connection OK, the saved API key is valid.');
    }

    public function test_nowpayments_test_connection_reports_key_rejected(): void
    {
        Setting::setSecret('nowpayments_api_key', self::FULL_KEY);

        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['message' => 'Invalid API key'], 401),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.settings.test-connection.nowpayments'))
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('error', 'NOWPayments: connection failed, the saved API key was rejected.');
    }

    /**
     * No key saved at all must report distinctly from a rejected key, and
     * must not even attempt the HTTP call (NowPaymentsService's
     * not_configured short-circuit). Http::fake([]) + assertNothingSent()
     * proves that, on top of preventStrayRequests() failing the test if it
     * regressed to calling out anyway.
     */
    public function test_nowpayments_test_connection_reports_not_configured(): void
    {
        Http::fake([]);

        $this->actingAs($this->admin())
            ->post(route('admin.settings.test-connection.nowpayments'))
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('error', 'NOWPayments: no API key is saved yet, enter one below and save before testing.');

        Http::assertNothingSent();
    }

    /**
     * A 500/invalid body is a different failure mode than a rejected key, * confirms the admin sees a distinct message, not the generic
     * "was rejected" text, when the gateway responds but not validly.
     */
    public function test_nowpayments_test_connection_reports_invalid_response(): void
    {
        Setting::setSecret('nowpayments_api_key', self::FULL_KEY);

        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['message' => 'Internal Server Error'], 500),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.settings.test-connection.nowpayments'))
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('error', 'NOWPayments: connection failed, the gateway returned an unexpected response.');
    }

    /**
     * A genuine transport failure (DNS, timeout, refused connection, not an
     * HTTP response at all) is a third distinct case from a rejected key or
     * an invalid response: NowPaymentsService::testConnection() doesn't
     * catch Illuminate's ConnectionException, so it bubbles up to the
     * controller's own try/catch, which reports the pre-existing generic
     * "could not reach the gateway" message rather than a lastFailureReason.
     */
    public function test_nowpayments_test_connection_reports_could_not_reach_gateway_on_connection_exception(): void
    {
        Setting::setSecret('nowpayments_api_key', self::FULL_KEY);

        Http::fake([
            'api.nowpayments.io/v1/balance' => fn () => throw new ConnectionException('Connection timed out'),
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.settings.test-connection.nowpayments'))
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('error', 'NOWPayments: could not reach the gateway. Please try again.');
    }

    /**
     * Neither test-connection button ever creates a real order/payment, * confirms only the read-only verify/balance endpoints are hit.
     */
    public function test_test_connection_never_calls_a_money_moving_endpoint(): void
    {
        // A key must be saved, or NowPaymentsService's not_configured
        // short-circuit skips the HTTP call entirely and this test would
        // trivially pass without exercising the request it's meant to check.
        Setting::setSecret('nowpayments_api_key', self::FULL_KEY);

        Http::fake([
            'payment-api-service.transactpay.ai/*' => Http::response(['error' => ['code' => 404]], 404),
            'api.nowpayments.io/*' => Http::response(['usdttrc20' => ['amount' => 0, 'pendingAmount' => 0]]),
        ]);

        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.settings.test-connection.transactpay'));
        $this->actingAs($admin)->post(route('admin.settings.test-connection.nowpayments'));

        Http::assertNotSent(fn ($request) => str_contains((string) $request->url(), '/payment/order/create')
            || str_contains((string) $request->url(), '/payment/order/pay')
            || str_contains((string) $request->url(), '/v1/payment'));
    }
}
