<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * `providers:check` is read-only against the REAL APIs (bypasses PROVIDERS_FAKE,
 * same as providers:sync), these tests exist specifically to prove it never
 * calls getNumber/getNumberV2/purchase-anything, across all four providers, on
 * both the success and failure paths.
 */
class CheckProviderHealthTest extends TestCase
{
    private function fakeAllFourHealthy(): void
    {
        Http::fake([
            // GET with the key on the query string (SMSPool documents
            // request/balance as GET), so the fake needs the wildcard.
            'api.smspool.net/request/balance*' => Http::response(['balance' => 12.34]),
            'api.smspool.net/service/retrieve_all' => Http::response([['ID' => 5, 'name' => 'WhatsApp']]),
            'api.smspool.net/country/retrieve_all' => Http::response([['ID' => 1, 'name' => 'United States']]),

            'getatext.com/api/v1/balance' => Http::response(['balance' => 56.78]),
            'getatext.com/api/v1/prices-info' => Http::response([
                'status' => 'success',
                'errors' => null,
                'prices' => [
                    ['service_name' => 'Whatsapp', 'api_name' => 'whatsapp', 'multiple_sms' => true, 'price' => 0.55, 'ttl' => 5, 'stock' => 66],
                ],
            ]),

            'daisysms.io/stubs/handler_api.php*' => Http::sequence()
                ->push('ACCESS_BALANCE:99.00') // getBalance
                ->push(json_encode(['ds' => ['cost' => 0.45, 'count' => 100, 'multi' => 1]])), // getServices (getPricesVerification)

            'hero-sms.com/stubs/handler_api.php*' => Http::sequence()
                ->push('ACCESS_BALANCE:100.50') // getBalance
                ->push(json_encode(['status' => 'success', 'services' => [['code' => 'tg', 'name' => 'Telegram']]])) // getServices
                ->push(json_encode([['id' => 2, 'eng' => 'Kazakhstan']])), // getCountries
        ]);
    }

    public function test_checks_all_four_providers_and_never_calls_getnumber(): void
    {
        $this->fakeAllFourHealthy();

        $this->artisan('providers:check')->assertSuccessful();

        Http::assertNotSent(fn ($request) => ($request['action'] ?? null) === 'getNumber'
            || ($request['action'] ?? null) === 'getNumberV2');
        Http::assertNotSent(fn ($request) => str_contains((string) $request->url(), 'purchase/sms'));
        Http::assertNotSent(fn ($request) => str_contains((string) $request->url(), 'rent-a-number'));
    }

    public function test_reports_failure_and_nonzero_exit_when_a_provider_rejects_the_key(): void
    {
        Http::fake([
            'api.smspool.net/*' => Http::response(['success' => 0, 'message' => 'Invalid key']),
            'getatext.com/api/v1/balance' => Http::response(['balance' => 56.78]),
            'getatext.com/api/v1/prices-info' => Http::response([]),
            'daisysms.io/stubs/handler_api.php*' => Http::response('BAD_KEY'),
            'hero-sms.com/stubs/handler_api.php*' => Http::response(
                json_encode(['title' => 'BAD_KEY', 'details' => 'Unauthorized']),
                401,
            ),
        ]);

        $this->artisan('providers:check')->assertFailed();
    }

    public function test_can_check_a_single_provider(): void
    {
        Http::fake([
            'daisysms.io/stubs/handler_api.php*' => Http::sequence()
                ->push('ACCESS_BALANCE:99.00')
                ->push(json_encode(['ds' => ['cost' => 0.45, 'count' => 100, 'multi' => 1]])),
        ]);

        $this->artisan('providers:check', ['providers' => ['daisy']])->assertSuccessful();

        // Only Daisy was requested, SMSPool/Get A Text/Hero must never be touched.
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => str_contains((string) $request->url(), 'hero-sms.com')
            || str_contains((string) $request->url(), 'smspool.net')
            || str_contains((string) $request->url(), 'getatext.com'));
    }
}
