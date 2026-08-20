<?php

namespace Tests\Unit\Providers;

use App\Enums\OrderStatus;
use App\Services\Providers\GetATextProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class GetATextProviderTest extends TestCase
{
    private function provider(): GetATextProvider
    {
        return new GetATextProvider(key: 'test-key', baseUrl: 'https://getatext.com/api/v1/');
    }

    public function test_get_countries_is_a_fixed_usa_only_entry(): void
    {
        $this->assertSame(
            [['code' => 'US', 'name' => 'United States']],
            $this->provider()->getCountries()->values()->all(),
        );
    }

    /**
     * Regression for a live bug: getServices() assumed a top-level `services`
     * wrapper key (and, before that, `service`/`name` fields that don't exist
     * in the official docs at all). The real envelope, confirmed against a
     * live response, wraps rows under `prices` alongside `status`/`errors`, * {"status":"success","errors":null,"prices":[...]}. providers:check
     * reported "Auth OK, 0 services" in production because of this.
     */
    public function test_get_services_maps_provider_shape_to_generic_shape(): void
    {
        Http::fake([
            'getatext.com/api/v1/prices-info' => Http::response([
                'status' => 'success',
                'errors' => null,
                'prices' => [
                    ['service_name' => 'Whatsapp', 'api_name' => 'whatsapp', 'multiple_sms' => true, 'price' => 0.55, 'ttl' => 5, 'stock' => 66],
                    ['service_name' => 'Telegram', 'api_name' => 'telegram', 'multiple_sms' => true, 'price' => 0.30, 'ttl' => 5, 'stock' => 120],
                ],
            ]),
        ]);

        $services = $this->provider()->getServices();

        $this->assertSame([
            ['code' => 'whatsapp', 'name' => 'Whatsapp'],
            ['code' => 'telegram', 'name' => 'Telegram'],
        ], $services->values()->all());
    }

    public function test_get_price_finds_the_matching_service_by_api_name(): void
    {
        Http::fake([
            'getatext.com/api/v1/prices-info' => Http::response([
                'status' => 'success',
                'errors' => null,
                'prices' => [
                    ['service_name' => 'Whatsapp', 'api_name' => 'whatsapp', 'price' => 0.55],
                    ['service_name' => 'Telegram', 'api_name' => 'telegram', 'price' => 0.30],
                ],
            ]),
        ]);

        $this->assertSame(0.30, $this->provider()->getPrice('US', 'telegram'));
    }

    public function test_purchase_number_rejects_non_usa_country(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Get A Text only serves USA numbers');

        $this->provider()->purchaseNumber('GB', 'whatsapp');
    }

    public function test_purchase_number_returns_dto_on_success(): void
    {
        Http::fake([
            'getatext.com/api/v1/rent-a-number' => Http::response([
                'id' => 'abc123',
                'status' => 'success',
                'message' => 'Rented',
                'errors' => null,
                'end_time' => '2026-07-11T12:10:00Z',
                'number' => '15551234567',
                'service_name' => 'WhatsApp',
                'price' => 0.60,
                'new_balance' => 99.40,
            ]),
        ]);

        $purchased = $this->provider()->purchaseNumber('US', 'whatsapp');

        $this->assertSame('abc123', $purchased->providerOrderId);
        $this->assertSame('15551234567', $purchased->phoneNumber);
        $this->assertSame(0.60, $purchased->cost);

        Http::assertSent(fn ($request) => $request->hasHeader('Auth', 'test-key')
            && $request['service'] === 'whatsapp');
    }

    /**
     * Our own 20-minute TTL ceiling (config/providers.php) must win when the
     * provider's own end_time is later.
     */
    public function test_purchase_number_uses_our_ttl_when_the_providers_end_time_is_later(): void
    {
        Http::fake([
            'getatext.com/api/v1/rent-a-number' => Http::response([
                'id' => 'abc123',
                'status' => 'success',
                'errors' => null,
                'end_time' => now()->addHour()->toIso8601String(), // longer than our 20-minute ceiling
                'number' => '15551234567',
                'price' => 0.60,
            ]),
        ]);

        $purchased = $this->provider()->purchaseNumber('US', 'whatsapp');

        $this->assertTrue($purchased->expiresAt->lessThanOrEqualTo(now()->addMinutes(21)));
        $this->assertTrue($purchased->expiresAt->greaterThan(now()->addMinutes(19)));
    }

    /**
     * GetAText's own end_time is IGNORED entirely (its timezone is unreliable),
     * so even a sooner-looking end_time never shortens the window, we always
     * use our own ~20-minute TTL.
     */
    public function test_purchase_number_ignores_the_providers_end_time_even_when_sooner(): void
    {
        Http::fake([
            'getatext.com/api/v1/rent-a-number' => Http::response([
                'id' => 'abc123',
                'status' => 'success',
                'errors' => null,
                'end_time' => now()->addMinutes(5)->toIso8601String(),
                'number' => '15551234567',
                'price' => 0.60,
            ]),
        ]);

        $purchased = $this->provider()->purchaseNumber('US', 'whatsapp');

        // Our 20-minute window, not the provider's 5-minute end_time.
        $this->assertTrue($purchased->expiresAt->greaterThan(now()->addMinutes(19)));
        $this->assertTrue($purchased->expiresAt->lessThanOrEqualTo(now()->addMinutes(21)));
    }

    /**
     * A past / bad end_time must NOT be honoured, a number we just rented can't
     * already be expired. Left unguarded, expires_at in the past makes the very
     * first status poll expire+refund+release the number seconds after purchase
     * (the "GetAText auto-cancels every order" bug). It must fall back to our
     * own TTL instead.
     */
    public function test_purchase_number_ignores_a_past_end_time_and_uses_our_ttl(): void
    {
        Http::fake([
            'getatext.com/api/v1/rent-a-number' => Http::response([
                'id' => 'abc123',
                'status' => 'success',
                'errors' => null,
                'end_time' => now()->subHour()->toIso8601String(), // already in the past
                'number' => '15551234567',
                'price' => 0.60,
            ]),
        ]);

        $purchased = $this->provider()->purchaseNumber('US', 'whatsapp');

        // Falls back to the ~20-minute ceiling, never a past expiry.
        $this->assertTrue($purchased->expiresAt->isFuture());
        $this->assertTrue($purchased->expiresAt->greaterThan(now()->addMinutes(19)));
        $this->assertTrue($purchased->expiresAt->lessThanOrEqualTo(now()->addMinutes(21)));
    }

    public function test_purchase_number_throws_on_failure(): void
    {
        Http::fake([
            'getatext.com/api/v1/rent-a-number' => Http::response([
                'id' => null,
                'status' => 'error',
                'message' => null,
                'errors' => 'Insufficient funds',
            ], 400),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Insufficient funds');

        $this->provider()->purchaseNumber('US', 'whatsapp');
    }

    public function test_check_status_reports_completed_when_code_present(): void
    {
        Http::fake([
            'getatext.com/api/v1/rental-status' => Http::response([
                'id' => 'abc123',
                'status' => 'active',
                'code' => '123456',
                'errors' => null,
            ]),
        ]);

        $result = $this->provider()->checkStatus('abc123');

        $this->assertSame(OrderStatus::Completed, $result->status);
        $this->assertSame('123456', $result->code);
    }

    public function test_check_status_reports_pending_when_no_code_yet(): void
    {
        Http::fake([
            'getatext.com/api/v1/rental-status' => Http::response([
                'id' => 'abc123',
                'status' => 'active',
                'code' => null,
            ]),
        ]);

        $result = $this->provider()->checkStatus('abc123');

        $this->assertSame(OrderStatus::Pending, $result->status);
    }

    public function test_check_status_reports_cancelled(): void
    {
        Http::fake([
            'getatext.com/api/v1/rental-status' => Http::response([
                'id' => 'abc123',
                'status' => 'cancelled',
                'code' => null,
            ]),
        ]);

        $result = $this->provider()->checkStatus('abc123');

        $this->assertSame(OrderStatus::Cancelled, $result->status);
    }

    public function test_cancel_order_returns_true_on_success(): void
    {
        Http::fake([
            'getatext.com/api/v1/cancel-rental' => Http::response([
                'id' => 'abc123',
                'status' => 'cancelled',
            ]),
        ]);

        $this->assertTrue($this->provider()->cancelOrder('abc123'));
    }

    public function test_resend_is_always_unsupported(): void
    {
        $this->assertFalse($this->provider()->resend('abc123'));
    }

    public function test_get_balance(): void
    {
        Http::fake([
            'getatext.com/api/v1/balance' => Http::response(['balance' => 42.50]),
        ]);

        $this->assertSame(42.50, $this->provider()->getBalance());
    }

    /**
     * A genuinely empty catalog (no `prices` key, or an empty one) must not
     * be silently swallowed, it logs a warning so it's distinguishable from
     * a still-wrong shape assumption, without another guess-and-redeploy cycle.
     */
    public function test_get_services_returns_empty_and_warns_when_prices_key_is_missing(): void
    {
        Log::spy();

        Http::fake([
            'getatext.com/api/v1/prices-info' => Http::response([
                'status' => 'success',
                'errors' => null,
            ]),
        ]);

        $this->assertSame([], $this->provider()->getServices()->values()->all());

        Log::shouldHaveReceived('warning')
            ->once()
            ->with('getatext.prices_info_empty', ['response_keys' => ['status', 'errors']]);
    }

    public function test_sync_catalog_maps_to_the_usa_country_and_skips_zero_stock(): void
    {
        Http::fake([
            'getatext.com/api/v1/prices-info' => Http::response([
                'status' => 'success',
                'errors' => null,
                'prices' => [
                    ['service_name' => 'Whatsapp', 'api_name' => 'whatsapp', 'price' => 0.55, 'stock' => 66],
                    ['service_name' => 'SoldOut', 'api_name' => 'soldout', 'price' => 0.10, 'stock' => 0],
                ],
            ]),
        ]);

        $rows = $this->provider()->syncCatalog();

        $this->assertCount(1, $rows);
        $this->assertSame([
            'provider_service_code' => 'whatsapp',
            'service_name' => 'Whatsapp',
            'provider_country_code' => 'US',
            'country_name' => 'United States',
            'cost' => 0.55,
        ], $rows->first());
    }
}
