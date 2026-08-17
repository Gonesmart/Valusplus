<?php

namespace Tests\Unit\Providers;

use App\Enums\OrderStatus;
use App\Services\Providers\SmsPoolProvider;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SmsPoolProviderTest extends TestCase
{
    private function provider(): SmsPoolProvider
    {
        return new SmsPoolProvider(key: 'test-key', baseUrl: 'https://api.smspool.net/');
    }

    public function test_get_services_maps_provider_shape_to_generic_shape(): void
    {
        Http::fake([
            'api.smspool.net/service/retrieve_all' => Http::response([
                ['ID' => 5, 'name' => 'WhatsApp', 'favourite' => 1],
                ['ID' => 6, 'name' => 'Telegram', 'favourite' => 0],
            ]),
        ]);

        $services = $this->provider()->getServices();

        $this->assertSame(
            [['code' => '5', 'name' => 'WhatsApp'], ['code' => '6', 'name' => 'Telegram']],
            $services->values()->all(),
        );
    }

    public function test_get_countries_maps_provider_shape_to_generic_shape(): void
    {
        Http::fake([
            'api.smspool.net/country/retrieve_all' => Http::response([
                ['ID' => 1, 'name' => 'United States', 'short_name' => 'US', 'region' => 'NA'],
            ]),
        ]);

        $countries = $this->provider()->getCountries();

        $this->assertSame([['code' => '1', 'name' => 'United States']], $countries->values()->all());
    }

    public function test_purchase_number_returns_dto_on_success(): void
    {
        Http::fake([
            'api.smspool.net/purchase/sms' => Http::response([
                'success' => 1,
                'number' => 15551234567,
                'phonenumber' => '15551234567',
                'order_id' => 987654,
                'cc' => 1,
                'country' => 'US',
                'service' => 'WhatsApp',
                'expires_in' => 600,
                'expiration' => '2026-07-11 12:00:00',
                'cost' => 0.25,
                'cost_in_cents' => 25,
                'message' => 'Number purchased',
            ]),
        ]);

        $purchased = $this->provider()->purchaseNumber('1', '5');

        $this->assertSame('987654', $purchased->providerOrderId);
        $this->assertSame('15551234567', $purchased->phoneNumber);
        $this->assertSame(0.25, $purchased->cost);
        $this->assertTrue($purchased->expiresAt->isAfter(now()));

        Http::assertSent(fn ($request) => $request['key'] === 'test-key'
            && $request['country'] === '1'
            && $request['service'] === '5');
    }

    /**
     * Our own 20-minute TTL ceiling (config/providers.php) must win when the
     * provider's own expires_in is longer, never hold a number past OUR
     * self-imposed window either, that's the point of having one.
     */
    public function test_purchase_number_uses_our_ttl_when_the_providers_expiry_is_longer(): void
    {
        Http::fake([
            'api.smspool.net/purchase/sms' => Http::response([
                'success' => 1,
                'phonenumber' => '15551234567',
                'order_id' => 987654,
                'expires_in' => 3600, // 60 minutes, longer than our 20-minute ceiling
                'cost' => 0.25,
                'message' => 'Number purchased',
            ]),
        ]);

        $purchased = $this->provider()->purchaseNumber('1', '5');

        $this->assertTrue($purchased->expiresAt->lessThanOrEqualTo(now()->addMinutes(21)));
        $this->assertTrue($purchased->expiresAt->greaterThan(now()->addMinutes(19)));
    }

    /**
     * The provider's own expiry must win when it's SOONER than our ceiling, * never extend past the provider's window, we'd hold a number they've
     * already released.
     */
    public function test_purchase_number_uses_providers_expiry_when_it_is_sooner(): void
    {
        Http::fake([
            'api.smspool.net/purchase/sms' => Http::response([
                'success' => 1,
                'phonenumber' => '15551234567',
                'order_id' => 987654,
                'expires_in' => 300, // 5 minutes, sooner than our 20-minute ceiling
                'cost' => 0.25,
                'message' => 'Number purchased',
            ]),
        ]);

        $purchased = $this->provider()->purchaseNumber('1', '5');

        $this->assertTrue($purchased->expiresAt->lessThanOrEqualTo(now()->addMinutes(6)));
        $this->assertTrue($purchased->expiresAt->greaterThan(now()->addMinutes(4)));
    }

    public function test_purchase_number_throws_on_out_of_stock(): void
    {
        Http::fake([
            'api.smspool.net/purchase/sms' => Http::response([
                'success' => 0,
                'message' => 'Out of stock',
                'errors' => 'OUT_OF_STOCK',
                'type' => 'OUT_OF_STOCK',
            ], 422),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Out of stock');

        $this->provider()->purchaseNumber('1', '5');
    }

    #[DataProvider('statusCodeProvider')]
    public function test_check_status_maps_numeric_status_codes(int $providerStatus, OrderStatus $expected): void
    {
        Http::fake([
            'api.smspool.net/sms/check' => Http::response([
                'status' => $providerStatus,
                'sms' => '123456',
                'full_sms' => 'Your code is 123456',
            ]),
        ]);

        $result = $this->provider()->checkStatus('987654');

        $this->assertSame($expected, $result->status);
        $this->assertSame('123456', $result->code);
    }

    public static function statusCodeProvider(): array
    {
        return [
            'pending' => [1, OrderStatus::Pending],
            'complete' => [3, OrderStatus::Completed],
            'refunded' => [6, OrderStatus::Refunded],
        ];
    }

    public function test_get_balance_reads_the_balance_over_a_post_with_the_key_in_the_body(): void
    {
        Http::fake([
            'api.smspool.net/request/balance' => Http::response(['balance' => 4.45]),
        ]);

        $this->assertSame(4.45, $this->provider()->getBalance());

        // POST with the key in the form body, SMSPool rejects the key on the
        // query string as "Invalid API key".
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_contains((string) $request->url(), 'request/balance')
            && $request['key'] === 'test-key');
    }

    /**
     * A balance response with NO numeric balance field must THROW, never
     * silently coerce to 0.0 (which the admin check would read as an empty
     * wallet). SMSPool's own error message is surfaced so the real cause,
     * e.g. an invalid key, is visible instead of a generic parse failure.
     */
    public function test_get_balance_throws_and_surfaces_smspools_error_message(): void
    {
        Http::fake([
            'api.smspool.net/request/balance' => Http::response([
                'success' => 0,
                'errors' => [['message' => 'Invalid API key']],
            ]),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid API key');

        $this->provider()->getBalance();
    }

    public function test_cancel_order_returns_true_on_success(): void
    {
        Http::fake([
            'api.smspool.net/cancel/sms' => Http::response([
                'success' => 1,
                'message' => 'Order cancelled, refunded 0.25 dollars.',
            ]),
        ]);

        $this->assertTrue($this->provider()->cancelOrder('987654'));
    }

    public function test_cancel_order_returns_false_on_failure(): void
    {
        Http::fake([
            'api.smspool.net/cancel/sms' => Http::response([
                'success' => 0,
                'message' => 'We could not find this order!',
            ]),
        ]);

        $this->assertFalse($this->provider()->cancelOrder('bad-id'));
    }

    public function test_resend_returns_true_on_success(): void
    {
        Http::fake([
            'api.smspool.net/resend/sms' => Http::response([
                'success' => 1,
                'message' => 'Resent',
                'order_id' => 987654,
                'charge' => 0,
            ]),
        ]);

        $this->assertTrue($this->provider()->resend('987654'));
    }

    /**
     * CONFIRMED via a real response: POST /sms/all_stock double-nests its
     * result, [[{row},{row},...}]], one outer element wrapping the actual
     * flat row array of {service, service_name, country, country_name, pool,
     * stock, price} rows, not the flat array the docs' example implied.
     */
    public function test_sync_catalog_unwraps_the_double_nested_response(): void
    {
        Http::fake([
            'api.smspool.net/sms/all_stock' => Http::response([
                [
                    ['service' => 846, 'service_name' => 'Snapchat', 'country' => 20, 'country_name' => 'Malaysia', 'pool' => 3, 'stock' => 1468, 'price' => '0.02'],
                ],
            ]),
        ]);

        $rows = $this->provider()->syncCatalog();

        $this->assertCount(1, $rows);
        $this->assertSame([
            'provider_service_code' => '846',
            'service_name' => 'Snapchat',
            'provider_country_code' => '20',
            'country_name' => 'Malaysia',
            'cost' => 0.02,
        ], $rows->first());
    }

    /**
     * Defensive fallback: if the API ever returns a flat array (matching the
     * docs' original example, rather than the confirmed double-nested shape),
     * syncCatalog() must still work rather than misparse it as a wrapper.
     */
    public function test_sync_catalog_also_handles_an_already_flat_response(): void
    {
        Http::fake([
            'api.smspool.net/sms/all_stock' => Http::response([
                ['service' => 846, 'service_name' => 'Snapchat', 'country' => 20, 'country_name' => 'Malaysia', 'pool' => 3, 'stock' => 1468, 'price' => '0.02'],
            ]),
        ]);

        $rows = $this->provider()->syncCatalog();

        $this->assertCount(1, $rows);
        $this->assertSame('846', $rows->first()['provider_service_code']);
    }

    /**
     * The same (service, country) pair can appear once per pool at a different
     * price, sync keeps only the cheapest, since purchaseNumber() doesn't pin
     * a specific pool and SMSPool auto-selects when one isn't given.
     */
    public function test_sync_catalog_keeps_the_cheapest_pool_per_service_country_pair(): void
    {
        Http::fake([
            'api.smspool.net/sms/all_stock' => Http::response([
                [
                    ['service' => 846, 'service_name' => 'Snapchat', 'country' => 20, 'country_name' => 'Malaysia', 'pool' => 3, 'stock' => 10, 'price' => '0.05'],
                    ['service' => 846, 'service_name' => 'Snapchat', 'country' => 20, 'country_name' => 'Malaysia', 'pool' => 7, 'stock' => 5, 'price' => '0.02'],
                ],
            ]),
        ]);

        $rows = $this->provider()->syncCatalog();

        $this->assertCount(1, $rows);
        $this->assertSame(0.02, $rows->first()['cost']);
    }

    /**
     * Same discipline as Daisy/Hero/Get A Text: a 0-stock row isn't
     * purchasable right now, so it's excluded rather than imported, still
     * true after unwrapping the double-nested response.
     */
    public function test_sync_catalog_skips_zero_stock_rows(): void
    {
        Http::fake([
            'api.smspool.net/sms/all_stock' => Http::response([
                [
                    ['service' => 846, 'service_name' => 'Snapchat', 'country' => 20, 'country_name' => 'Malaysia', 'pool' => 3, 'stock' => 0, 'price' => '0.02'],
                    ['service' => 1, 'service_name' => 'WhatsApp', 'country' => 1, 'country_name' => 'United States', 'pool' => 7, 'stock' => 200, 'price' => '0.24'],
                ],
            ]),
        ]);

        $rows = $this->provider()->syncCatalog();

        $this->assertCount(1, $rows);
        $this->assertSame('1', $rows->first()['provider_service_code']);
    }
}
