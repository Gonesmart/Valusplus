<?php

namespace Tests\Unit\Providers;

use App\Enums\OrderStatus;
use App\Exceptions\Providers\ProviderApiException;
use App\Services\Providers\HeroProvider;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class HeroProviderTest extends TestCase
{
    private function provider(): HeroProvider
    {
        return new HeroProvider(key: 'test-key', baseUrl: 'https://hero-sms.com/stubs/handler_api.php');
    }

    public function test_get_countries_maps_provider_shape_to_generic_shape(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response(json_encode([
                ['id' => 2, 'rus' => 'Казахстан', 'eng' => 'Kazakhstan', 'visible' => 1, 'retry' => 1],
            ])),
        ]);

        $countries = $this->provider()->getCountries();

        $this->assertSame([['code' => '2', 'name' => 'Kazakhstan']], $countries->values()->all());
    }

    public function test_get_services_maps_provider_shape_to_generic_shape(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response(json_encode([
                'status' => 'success',
                'services' => [['code' => 'tg', 'name' => 'Telegram']],
            ])),
        ]);

        $services = $this->provider()->getServices();

        $this->assertSame([['code' => 'tg', 'name' => 'Telegram']], $services->values()->all());
    }

    /**
     * CONFIRMED from a live getPrices?country=177 response: the country ID wraps
     * the whole service-code map — {"177": {"ccu": {...}, "am": {...}, ...}} — not
     * the array-wrapped shape an earlier reading of the docs' truncated example
     * assumed. That wrong assumption silently dropped every real row in production
     * (this is the regression this test guards).
     */
    public function test_get_price_reads_the_country_id_wrapped_response_shape(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response(json_encode([
                '2' => ['tg' => ['cost' => 0.08, 'count' => 25370, 'physicalCount' => 14528]],
            ])),
        ]);

        $this->assertSame(0.08, $this->provider()->getPrice('2', 'tg'));
    }

    public function test_purchase_number_requires_max_price(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('max_price');

        $this->provider()->purchaseNumber('2', 'tg');
    }

    public function test_purchase_number_sends_max_price_as_maxprice_on_every_rent_call(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response(json_encode([
                'activationId' => '635468024',
                'phoneNumber' => '79584000000',
                'activationCost' => 12.5,
                'currency' => 840,
                'countryCode' => 6,
                'countryPhoneCode' => 62,
                'canGetAnotherSms' => true,
                'activationTime' => '2026-02-18T16:11:33+00:00',
                'activationEndTime' => '2026-02-18T18:11:23+00:00',
                'activationOperator' => 'any',
            ])),
        ]);

        $purchased = $this->provider()->purchaseNumber('2', 'tg', ['max_price' => 15.0]);

        $this->assertSame('635468024', $purchased->providerOrderId);
        $this->assertSame('79584000000', $purchased->phoneNumber);
        $this->assertSame(12.5, $purchased->cost);
        $this->assertSame('2026-02-18T18:11:23+00:00', $purchased->expiresAt->toIso8601String());

        Http::assertSent(fn ($request) => $request['api_key'] === 'test-key'
            && $request['action'] === 'getNumberV2'
            && $request['service'] === 'tg'
            && $request['country'] === '2'
            && (float) $request['maxPrice'] === 15.0);
    }

    /**
     * Regression for a live bug: a production Hero order expired 200 minutes
     * after creation instead of our intended 20 — the old ternary only fell
     * back to our TTL when the provider returned NOTHING, so a long provider
     * expiry always won outright. Our own ceiling must clamp it.
     */
    public function test_purchase_number_clamps_a_long_provider_expiry_to_our_ttl(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response(json_encode([
                'activationId' => '635468024',
                'phoneNumber' => '79584000000',
                'activationCost' => 12.5,
                'activationEndTime' => now()->addMinutes(200)->toIso8601String(),
            ])),
        ]);

        $purchased = $this->provider()->purchaseNumber('2', 'tg', ['max_price' => 15.0]);

        $this->assertTrue($purchased->expiresAt->lessThanOrEqualTo(now()->addMinutes(21)));
        $this->assertTrue($purchased->expiresAt->greaterThan(now()->addMinutes(19)));
    }

    /**
     * The provider's own expiry must still win when it's SOONER than our
     * ceiling — never extend past the provider's window, we'd hold a number
     * they've already released.
     */
    public function test_purchase_number_uses_the_providers_expiry_when_it_is_sooner(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response(json_encode([
                'activationId' => '635468024',
                'phoneNumber' => '79584000000',
                'activationCost' => 12.5,
                'activationEndTime' => now()->addMinutes(5)->toIso8601String(),
            ])),
        ]);

        $purchased = $this->provider()->purchaseNumber('2', 'tg', ['max_price' => 15.0]);

        $this->assertTrue($purchased->expiresAt->lessThanOrEqualTo(now()->addMinutes(6)));
        $this->assertTrue($purchased->expiresAt->greaterThan(now()->addMinutes(4)));
    }

    public function test_purchase_number_throws_typed_exception_on_sentinel_error(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response('NO_BALANCE'),
        ]);

        try {
            $this->provider()->purchaseNumber('2', 'tg', ['max_price' => 15.0]);
            $this->fail('Expected ProviderApiException was not thrown.');
        } catch (ProviderApiException $e) {
            $this->assertSame('NO_BALANCE', $e->sentinel);
        }
    }

    public function test_check_status_uses_the_same_v1_text_dialect_as_daisy(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response('STATUS_OK:9876'),
        ]);

        $result = $this->provider()->checkStatus('635468024');

        $this->assertSame(OrderStatus::Completed, $result->status);
        $this->assertSame('9876', $result->code);
    }

    public function test_cancel_order_returns_true_on_http_204(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response('', 204),
        ]);

        $this->assertTrue($this->provider()->cancelOrder('635468024'));
    }

    public function test_resend_returns_true_on_access_retry_get(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response('ACCESS_RETRY_GET'),
        ]);

        $this->assertTrue($this->provider()->resend('635468024'));
    }

    public function test_get_balance_parses_access_balance(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response('ACCESS_BALANCE:100.5'),
        ]);

        $this->assertSame(100.5, $this->provider()->getBalance());
    }

    public function test_sync_catalog_calls_get_prices_once_per_country(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::sequence()
                // getCountries()
                ->push(json_encode([
                    ['id' => 2, 'eng' => 'Kazakhstan'],
                ]))
                // getServices()
                ->push(json_encode(['status' => 'success', 'services' => [['code' => 'tg', 'name' => 'Telegram']]]))
                // getPrices(country: 2) — country-ID-wrapped shape, confirmed live.
                ->push(json_encode([
                    '2' => ['tg' => ['cost' => 0.08, 'count' => 100]],
                ])),
        ]);

        $rows = $this->provider()->syncCatalog();

        $this->assertCount(1, $rows);
        $this->assertSame([
            'provider_service_code' => 'tg',
            'service_name' => 'Telegram',
            'provider_country_code' => '2',
            'country_name' => 'Kazakhstan',
            'cost' => 0.08,
        ], $rows->first());
    }

    /**
     * Matches the exact shape captured from a live getPrices?country=177 response:
     * multiple services nested under one country-ID key. Also proves the count > 0
     * filter — 'am' has 0 available numbers and must be excluded, unlike 'ccu'.
     */
    public function test_sync_catalog_unwraps_multiple_services_under_one_country_and_skips_zero_stock(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::sequence()
                ->push(json_encode([['id' => 177, 'eng' => 'USA']]))
                ->push(json_encode(['status' => 'success', 'services' => [
                    ['code' => 'ccu', 'name' => 'Uber'],
                    ['code' => 'am', 'name' => 'Amazon'],
                ]]))
                ->push(json_encode([
                    '177' => [
                        'ccu' => ['cost' => 0.11, 'count' => 535, 'physicalCount' => 320],
                        'am' => ['cost' => 0.11, 'count' => 0, 'physicalCount' => 0],
                    ],
                ])),
        ]);

        $rows = $this->provider()->syncCatalog();

        $this->assertCount(1, $rows);
        $this->assertSame('ccu', $rows->first()['provider_service_code']);
    }

    /**
     * Regression for a live bug, confirmed against a real BAD_KEY response captured
     * via curl: Hero reports errors as a JSON object —
     * {"title":"BAD_KEY","details":"Unauthorized"} — NOT the plain-text
     * SMS-Activate sentinel dialect. json_decode() succeeds on it, so it used to
     * flow silently into getCountries()'s array-shaped lookups and produce an
     * empty/garbage result rather than a clear error. Must throw instead.
     */
    public function test_get_countries_throws_on_the_json_error_object_shape(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::response(
                json_encode(['title' => 'BAD_KEY', 'details' => 'Unauthorized']),
                401,
            ),
        ]);

        try {
            $this->provider()->getCountries();
            $this->fail('Expected ProviderApiException was not thrown.');
        } catch (ProviderApiException $e) {
            $this->assertSame('BAD_KEY', $e->sentinel);
            $this->assertSame('BAD_KEY: Unauthorized', $e->getMessage());
        }
    }

    /**
     * Same shape, but on the actual endpoint the live bug report was about:
     * getPrices (called per-country by syncCatalog()).
     */
    public function test_sync_catalog_throws_when_get_prices_returns_the_json_error_shape(): void
    {
        Http::fake([
            'hero-sms.com/stubs/handler_api.php*' => Http::sequence()
                ->push(json_encode([['id' => 2, 'eng' => 'Kazakhstan']])) // getCountries() succeeds
                ->push(json_encode(['status' => 'success', 'services' => []])) // getServices() succeeds
                ->push(json_encode(['title' => 'BAD_KEY', 'details' => 'Unauthorized']), 401), // getPrices() fails
        ]);

        try {
            $this->provider()->syncCatalog();
            $this->fail('Expected ProviderApiException was not thrown.');
        } catch (ProviderApiException $e) {
            $this->assertSame('BAD_KEY', $e->sentinel);
        }
    }
}
