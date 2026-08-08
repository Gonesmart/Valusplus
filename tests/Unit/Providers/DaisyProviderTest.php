<?php

namespace Tests\Unit\Providers;

use App\Enums\OrderStatus;
use App\Exceptions\Providers\ProviderApiException;
use App\Services\Providers\DaisyProvider;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class DaisyProviderTest extends TestCase
{
    private function provider(): DaisyProvider
    {
        return new DaisyProvider(key: 'test-key', baseUrl: 'https://daisysms.io/stubs/handler_api.php');
    }

    public function test_get_countries_is_a_fixed_usa_only_entry(): void
    {
        $this->assertSame(
            [['code' => 'US', 'name' => 'United States']],
            $this->provider()->getCountries()->values()->all(),
        );
    }

    public function test_purchase_number_rejects_non_usa_country(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Daisy only serves USA numbers');

        $this->provider()->purchaseNumber('GB', 'ds', ['max_price' => 1.5]);
    }

    public function test_purchase_number_requires_max_price(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('max_price');

        $this->provider()->purchaseNumber('US', 'ds');
    }

    public function test_purchase_number_sends_max_price_on_every_rent_call(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(
                'ACCESS_NUMBER:999999:13476711222',
                200,
                ['X-Price' => '0.45'],
            ),
        ]);

        $purchased = $this->provider()->purchaseNumber('US', 'ds', ['max_price' => 0.55]);

        $this->assertSame('999999', $purchased->providerOrderId);
        $this->assertSame('13476711222', $purchased->phoneNumber);
        $this->assertSame(0.45, $purchased->cost);
        $this->assertTrue($purchased->expiresAt->isAfter(now()));

        Http::assertSent(fn ($request) => $request['api_key'] === 'test-key'
            && $request['action'] === 'getNumber'
            && $request['service'] === 'ds'
            && (float) $request['max_price'] === 0.55);
    }

    /**
     * Unlike SMSPool/Get A Text/Hero, Daisy's official getNumber response
     * carries no expiry field at all (confirmed directly against the docs —
     * just ACCESS_NUMBER:id:phone, no timing data), so there is no provider
     * expiry to ever take a min() of. Only one TTL test exists here — not
     * the "provider expiry wins when sooner" pair the other three
     * providers get — because that case cannot happen: our own ceiling is
     * the only value this method ever has to work with.
     */
    public function test_purchase_number_always_uses_our_ttl_since_the_provider_returns_no_expiry(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(
                'ACCESS_NUMBER:999999:13476711222',
                200,
                ['X-Price' => '0.45'],
            ),
        ]);

        $purchased = $this->provider()->purchaseNumber('US', 'ds', ['max_price' => 0.55]);

        $this->assertTrue($purchased->expiresAt->lessThanOrEqualTo(now()->addMinutes(21)));
        $this->assertTrue($purchased->expiresAt->greaterThan(now()->addMinutes(19)));
    }

    public function test_purchase_number_throws_typed_exception_on_max_price_exceeded(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response('MAX_PRICE_EXCEEDED'),
        ]);

        try {
            $this->provider()->purchaseNumber('US', 'ds', ['max_price' => 0.10]);
            $this->fail('Expected ProviderApiException was not thrown.');
        } catch (ProviderApiException $e) {
            $this->assertSame('MAX_PRICE_EXCEEDED', $e->sentinel);
        }
    }

    public function test_check_status_reports_completed_with_code(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response('STATUS_OK:12345'),
        ]);

        $result = $this->provider()->checkStatus('308');

        $this->assertSame(OrderStatus::Completed, $result->status);
        $this->assertSame('12345', $result->code);
    }

    public function test_check_status_reports_pending_while_waiting(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response('STATUS_WAIT_CODE'),
        ]);

        $result = $this->provider()->checkStatus('308');

        $this->assertSame(OrderStatus::Pending, $result->status);
        $this->assertNull($result->code);
    }

    public function test_check_status_reports_cancelled(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response('STATUS_CANCEL'),
        ]);

        $result = $this->provider()->checkStatus('308');

        $this->assertSame(OrderStatus::Cancelled, $result->status);
    }

    public function test_cancel_order_returns_true_on_access_cancel(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response('ACCESS_CANCEL'),
        ]);

        $this->assertTrue($this->provider()->cancelOrder('308'));
    }

    public function test_resend_is_always_unsupported(): void
    {
        $this->assertFalse($this->provider()->resend('308'));
    }

    public function test_get_balance_parses_access_balance(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response('ACCESS_BALANCE:50.30'),
        ]);

        $this->assertSame(50.30, $this->provider()->getBalance());
    }

    /**
     * CONFIRMED shape from a live response: flat {serviceCode: {cost, count,
     * multi}} — no country nesting. This is the regression for the actual live
     * bug: the old row-builder assumed a nested country level that doesn't
     * exist, silently dropping every row despite a successful 200 response.
     */
    public function test_sync_catalog_maps_flat_prices_to_the_usa_country(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(json_encode([
                'ds' => ['cost' => 0.45, 'count' => 120, 'multi' => 1],
                'go' => ['cost' => 0.60, 'count' => 40, 'multi' => 1],
            ])),
        ]);

        $rows = $this->provider()->syncCatalog();

        $this->assertCount(2, $rows);
        $this->assertSame([
            'provider_service_code' => 'ds',
            'service_name' => 'ds',
            'provider_country_code' => 'US',
            'country_name' => 'United States',
            'cost' => 0.45,
        ], $rows->firstWhere('provider_service_code', 'ds'));
    }

    public function test_sync_catalog_skips_zero_stock_services(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response(json_encode([
                'ds' => ['cost' => 0.45, 'count' => 120, 'multi' => 1],
                'sold_out' => ['cost' => 0.30, 'count' => 0, 'multi' => 1],
            ])),
        ]);

        $rows = $this->provider()->syncCatalog();

        $this->assertCount(1, $rows);
        $this->assertSame('ds', $rows->first()['provider_service_code']);
    }

    /**
     * Regression for a live bug: a BAD_KEY response used to be silently swallowed
     * by decodeJsonBody() (it doesn't start with '{') and syncCatalog() would
     * return an EMPTY collection — reported by the CLI as "Synced 0 catalog
     * row(s)" with no indication anything failed. Must throw instead.
     */
    public function test_sync_catalog_throws_on_bad_key_instead_of_silently_returning_nothing(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::response('BAD_KEY'),
        ]);

        try {
            $this->provider()->syncCatalog();
            $this->fail('Expected ProviderApiException was not thrown.');
        } catch (ProviderApiException $e) {
            $this->assertSame('BAD_KEY', $e->sentinel);
        }
    }
}
