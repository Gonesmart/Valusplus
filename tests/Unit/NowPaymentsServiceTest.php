<?php

namespace Tests\Unit;

use App\Services\PaymentGateways\NowPaymentsService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * verifyIpnSignature() makes zero HTTP calls (pure function over two
 * strings) — nothing here needs Http::fake(); the base TestCase's global
 * Http::preventStrayRequests() (see tests/TestCase.php) already guarantees
 * a stray network call anywhere in the suite fails loudly.
 *
 * Every expected signature below was precomputed INDEPENDENTLY of
 * NowPaymentsService — a throwaway script reimplemented the sort -> encode
 * -> hmac chain by hand and printed the resulting hex digests, which are
 * hardcoded here. This avoids a tautological test (the class validating its
 * own output).
 */
class NowPaymentsServiceTest extends TestCase
{
    private const SECRET = 'test-ipn-secret-do-not-use';

    /**
     * Real webhook shape (payment_id/payment_status/actually_paid/purchase_id/
     * nested fee object), plus an ipn_callback_url containing a `/` to exercise
     * the JSON_UNESCAPED_SLASHES requirement.
     */
    private const RAW_BODY = '{"payment_id":123456789,"parent_payment_id":null,"payment_status":"finished","pay_address":"address","payin_extra_id":null,"price_amount":1,"price_currency":"usd","pay_amount":15,"actually_paid":15,"pay_currency":"trx","order_id":null,"order_description":null,"purchase_id":"123456789","outcome_amount":14.8106,"outcome_currency":"trx","ipn_callback_url":"https://deraauth.com/webhooks/nowpayments","fee":{"currency":"btc","depositFee":0.09853637216235617,"withdrawalFee":0,"serviceFee":0}}';

    /**
     * Identical to RAW_BODY except the nested `fee` object's keys are in a
     * different physical order — top-level order and every other byte are
     * unchanged. Isolates exactly one variable: does the implementation
     * recurse into nested objects, or only sort the top level.
     */
    private const RAW_BODY_FEE_REORDERED = '{"payment_id":123456789,"parent_payment_id":null,"payment_status":"finished","pay_address":"address","payin_extra_id":null,"price_amount":1,"price_currency":"usd","pay_amount":15,"actually_paid":15,"pay_currency":"trx","order_id":null,"order_description":null,"purchase_id":"123456789","outcome_amount":14.8106,"outcome_currency":"trx","ipn_callback_url":"https://deraauth.com/webhooks/nowpayments","fee":{"serviceFee":0,"withdrawalFee":0,"depositFee":0.09853637216235617,"currency":"btc"}}';

    /** RAW_BODY with actually_paid changed from 15 to 999. */
    private const RAW_BODY_TAMPERED = '{"payment_id":123456789,"parent_payment_id":null,"payment_status":"finished","pay_address":"address","payin_extra_id":null,"price_amount":1,"price_currency":"usd","pay_amount":15,"actually_paid":999,"pay_currency":"trx","order_id":null,"order_description":null,"purchase_id":"123456789","outcome_amount":14.8106,"outcome_currency":"trx","ipn_callback_url":"https://deraauth.com/webhooks/nowpayments","fee":{"currency":"btc","depositFee":0.09853637216235617,"withdrawalFee":0,"serviceFee":0}}';

    /** hmac-sha512(canonical(RAW_BODY), SECRET) with JSON_UNESCAPED_SLASHES. */
    private const VALID_SIGNATURE = 'e7dc164f68d8a284c593866a5a288c353b5cf1654db59d27c7747873ae958bdc7557e462a6bbeeff21b0c31256e3787e2854c632d57e6c5ed7f41bea541443ef';

    /**
     * Same canonical payload, signed WITHOUT JSON_UNESCAPED_SLASHES (i.e.
     * `/` escaped to `\/` before hashing) — proves the implementation must
     * specifically use the flag, not default json_encode() behavior.
     */
    private const SIGNATURE_WITHOUT_UNESCAPED_SLASHES = 'b448b3766795717904f0a2d8172c43bbc58515a31d56050efa05d0fa2092e985c6cbf3d58046ae25398eaaab585ec27f852c24c5dd68341908d3082602b51025';

    private function service(): NowPaymentsService
    {
        return new NowPaymentsService(self::SECRET);
    }

    public function test_valid_signature_passes(): void
    {
        $this->assertTrue($this->service()->verifyIpnSignature(self::RAW_BODY, self::VALID_SIGNATURE));
    }

    public function test_tampered_body_fails(): void
    {
        $this->assertFalse($this->service()->verifyIpnSignature(self::RAW_BODY_TAMPERED, self::VALID_SIGNATURE));
    }

    public function test_missing_signature_header_fails(): void
    {
        $this->assertFalse($this->service()->verifyIpnSignature(self::RAW_BODY, null));
        $this->assertFalse($this->service()->verifyIpnSignature(self::RAW_BODY, ''));
    }

    /**
     * Both raw bodies canonicalize to the identical sorted structure and
     * must verify against the SAME precomputed signature — proving the
     * nested fee object is recursively sorted, not just the top level.
     */
    public function test_nested_fee_object_sorts_correctly(): void
    {
        $this->assertTrue($this->service()->verifyIpnSignature(self::RAW_BODY, self::VALID_SIGNATURE));
        $this->assertTrue($this->service()->verifyIpnSignature(self::RAW_BODY_FEE_REORDERED, self::VALID_SIGNATURE));
    }

    public function test_json_unescaped_slashes_matters(): void
    {
        $this->assertFalse($this->service()->verifyIpnSignature(self::RAW_BODY, self::SIGNATURE_WITHOUT_UNESCAPED_SLASHES));
        $this->assertTrue($this->service()->verifyIpnSignature(self::RAW_BODY, self::VALID_SIGNATURE));
    }

    public function test_wrong_secret_fails(): void
    {
        $wrongSecretService = new NowPaymentsService('a-completely-different-secret');

        $this->assertFalse($wrongSecretService->verifyIpnSignature(self::RAW_BODY, self::VALID_SIGNATURE));
    }

    public function test_empty_body_fails(): void
    {
        $this->assertFalse($this->service()->verifyIpnSignature('', self::VALID_SIGNATURE));
    }

    public function test_malformed_json_fails(): void
    {
        $this->assertFalse($this->service()->verifyIpnSignature('{not valid json', self::VALID_SIGNATURE));
    }

    /**
     * testConnection() — the one minimal, explicitly-authorized read-only
     * HTTP call (GET /v1/balance). Deliberately NOT GET /v1/status, which
     * needs no auth at all and so can't prove anything about the key.
     */
    public function test_test_connection_returns_true_when_key_authenticates(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['usdttrc20' => ['amount' => 0, 'pendingAmount' => 0]]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->assertTrue($service->testConnection());

        Http::assertSent(fn ($request) => $request->hasHeader('x-api-key', 'a-valid-key'));
    }

    public function test_test_connection_returns_false_on_401(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['message' => 'Invalid API key'], 401),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-bad-key');

        $this->assertFalse($service->testConnection());
    }

    public function test_test_connection_returns_false_on_403(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['message' => 'Forbidden'], 403),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-bad-key');

        $this->assertFalse($service->testConnection());
        $this->assertSame('key_rejected', $service->lastFailureReason());
    }

    /**
     * A 500 is not a 401/403, so the old `! in_array($status, [401, 403])`
     * check returned true here — a false green. It proves nothing about the
     * key; it must return false.
     */
    public function test_test_connection_returns_false_on_500(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['message' => 'Internal Server Error'], 500),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'some-key');

        $this->assertFalse($service->testConnection());
        $this->assertSame('invalid_response', $service->lastFailureReason());
    }

    /**
     * A 200 with an HTML body (e.g. a proxy/captive-portal interstitial) is
     * not a 401/403 either under the old check, and also isn't valid JSON —
     * must return false, not silently pass.
     */
    public function test_test_connection_returns_false_on_html_body(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response('<html><body>502 Bad Gateway</body></html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'some-key');

        $this->assertFalse($service->testConnection());
        $this->assertSame('invalid_response', $service->lastFailureReason());
    }

    /**
     * Valid JSON, 200 status, but an error envelope rather than the
     * documented {"<currency>": {"amount": ...}} balance shape — must not
     * be mistaken for success.
     */
    public function test_test_connection_returns_false_on_json_error_envelope(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['status' => 'error', 'message' => 'something went wrong'], 200),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'some-key');

        $this->assertFalse($service->testConnection());
        $this->assertSame('invalid_response', $service->lastFailureReason());
    }

    public function test_last_failure_reason_is_key_rejected_on_401(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['message' => 'Invalid API key'], 401),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-bad-key');
        $service->testConnection();

        $this->assertSame('key_rejected', $service->lastFailureReason());
    }

    public function test_last_failure_reason_is_invalid_response_on_500(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['message' => 'Internal Server Error'], 500),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'some-key');
        $service->testConnection();

        $this->assertSame('invalid_response', $service->lastFailureReason());
    }

    public function test_last_failure_reason_is_null_after_a_successful_connection(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['usdttrc20' => ['amount' => 0, 'pendingAmount' => 0]]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');
        $service->testConnection();

        $this->assertNull($service->lastFailureReason());
    }

    /**
     * json_decode('{}', true) and json_decode('[]', true) both collapse to
     * PHP `[]` — a naive "is it a non-empty array" check can't tell a
     * legitimate empty balance object apart from a rejected empty list.
     * A fresh NOWPayments account with zero currency balances returns `{}`
     * and must still count as a successful, authenticated connection.
     */
    public function test_test_connection_returns_true_on_empty_balance_object(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response('{}', 200, ['Content-Type' => 'application/json']),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->assertTrue($service->testConnection());
        $this->assertNull($service->lastFailureReason());
    }

    /**
     * The exact case the assoc-flag switch in looksLikeBalanceResponse()
     * exists to handle: an empty JSON LIST ('[]') must be rejected, unlike
     * an empty JSON OBJECT ('{}', see the empty-balance-object test above).
     * Both decode to the same PHP `[]` under json_decode(..., true) — if
     * the implementation ever reverted to that assoc decode, this is the
     * test that would catch it (the empty-object test alone would not,
     * since a naive "non-empty array" check happens to also reject `[]`
     * for the wrong reason).
     */
    public function test_test_connection_returns_false_on_empty_json_list(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response('[]', 200, ['Content-Type' => 'application/json']),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'some-key');

        $this->assertFalse($service->testConnection());
        $this->assertSame('invalid_response', $service->lastFailureReason());
    }

    /** Same as above, but a non-empty list — must also be rejected. */
    public function test_test_connection_returns_false_on_non_empty_json_list(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response('[1,2]', 200, ['Content-Type' => 'application/json']),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'some-key');

        $this->assertFalse($service->testConnection());
        $this->assertSame('invalid_response', $service->lastFailureReason());
    }

    /**
     * Pins the property_exists($value, 'amount') check directly: a
     * currency-keyed object whose value object is missing "amount" (e.g.
     * only "pendingAmount") must not be mistaken for the documented shape.
     * The error-envelope test only exercises a STRING value; this covers an
     * object value that's still the wrong shape.
     */
    public function test_test_connection_returns_false_when_currency_value_missing_amount(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/balance' => Http::response(['usdttrc20' => ['pendingAmount' => 0]], 200),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'some-key');

        $this->assertFalse($service->testConnection());
        $this->assertSame('invalid_response', $service->lastFailureReason());
    }

    /**
     * An empty-string key (e.g. a blank .env value, or Settings/config both
     * unset) must short-circuit to false WITHOUT an HTTP call — otherwise a
     * blank x-api-key header would come back 401 and misreport as
     * 'key_rejected' rather than "nothing is configured yet". Deliberately
     * passes '' rather than null: null would fall through the constructor's
     * `??` to the real Settings/.env resolution chain, making the test's
     * outcome depend on whatever happens to be configured in this
     * environment rather than on the guard itself. No Http::fake is
     * registered here on purpose: the base TestCase's global
     * Http::preventStrayRequests() means this test fails loudly if the
     * implementation regresses to making the call anyway.
     */
    public function test_test_connection_returns_false_when_key_is_blank_string(): void
    {
        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: '');

        $this->assertFalse($service->testConnection());
        $this->assertSame('not_configured', $service->lastFailureReason());
    }

    /**
     * createPayment() — POST /v1/payment. The happy-path fixture mirrors the
     * documented 201 response shape (nowpayments-endpoints.md #5) field for
     * field, so every DTO property can be pinned against a known value.
     */
    public function test_create_payment_maps_every_documented_field_onto_the_dto(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response([
                'payment_id' => '5745459419',
                'payment_status' => 'waiting',
                'pay_address' => '3EZ2uTdVDAMFXTfc6uLDDKR6o8qKBZXVkj',
                'price_amount' => 50,
                'price_currency' => 'usd',
                'pay_amount' => 0.17070286,
                'pay_currency' => 'btc',
                'order_id' => 'REF-CREATETEST',
                'purchase_id' => '5837122679',
                'expiration_estimate_date' => '2020-12-23T15:00:22.742Z',
            ], 201),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $dto = $service->createPayment(
            priceAmountUsd: 50,
            payCurrency: 'btc',
            orderId: 'REF-CREATETEST',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );

        $this->assertSame('5745459419', $dto->paymentId);
        $this->assertSame('3EZ2uTdVDAMFXTfc6uLDDKR6o8qKBZXVkj', $dto->payAddress);
        $this->assertSame('btc', $dto->payCurrency);
        $this->assertSame(0.17070286, $dto->payAmount);
        $this->assertSame(50.0, $dto->priceAmount);
        $this->assertSame('2020-12-23T15:00:22.742Z', $dto->expirationEstimateDate);
        $this->assertSame('5837122679', $dto->purchaseId);
    }

    public function test_create_payment_sends_is_fixed_rate_and_is_fee_paid_by_user_as_true(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response([
                'payment_id' => '1', 'pay_address' => 'addr',
                'pay_amount' => 0.001, 'price_amount' => 50,
            ], 201),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $service->createPayment(
            priceAmountUsd: 50,
            payCurrency: 'btc',
            orderId: 'REF-FLAGSTEST',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );

        Http::assertSent(function ($request) {
            return $request['is_fixed_rate'] === true
                && $request['is_fee_paid_by_user'] === true;
        });
    }

    /**
     * NOWPayments already deducts its own 0.5% fee on their side — the
     * price_amount we send must be the raw USD deposit amount, unmarked-up.
     */
    public function test_create_payment_applies_no_markup_to_price_amount(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response([
                'payment_id' => '1', 'pay_address' => 'addr',
                'pay_amount' => 0.001, 'price_amount' => 37.4199,
            ], 201),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $service->createPayment(
            priceAmountUsd: 37.4199,
            payCurrency: 'btc',
            orderId: 'REF-MARKUPTEST',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );

        Http::assertSent(function ($request) {
            $this->assertEqualsWithDelta(37.4199, $request['price_amount'], 0.0001);

            return true;
        });
    }

    /**
     * order_id is our gateway_reference — the only thing that ties an
     * upstream NOWPayments payment back to our deposit row. If it, or any
     * of the other pass-through params, were dropped or misnamed, no
     * existing test above would catch it (they only assert the two
     * hardcoded rate flags and the price_amount figure).
     */
    public function test_create_payment_sends_the_remaining_documented_request_params(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response([
                'payment_id' => '1', 'pay_address' => 'addr',
                'pay_amount' => 0.001, 'price_amount' => 50,
            ], 201),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $service->createPayment(
            priceAmountUsd: 50,
            payCurrency: 'ltc',
            orderId: 'REF-PARAMSTEST',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );

        Http::assertSent(function ($request) {
            return $request['price_currency'] === 'usd'
                && $request['pay_currency'] === 'ltc'
                && $request['order_id'] === 'REF-PARAMSTEST'
                && $request['ipn_callback_url'] === 'https://deraauth.com/webhooks/nowpayments';
        });
    }

    public function test_create_payment_throws_when_response_is_missing_pay_amount(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response([
                'payment_id' => '1', 'pay_address' => 'addr',
                'price_amount' => 50,
            ], 201),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->createPayment(
            priceAmountUsd: 50,
            payCurrency: 'btc',
            orderId: 'REF-NOPAYAMOUNT',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );
    }

    public function test_create_payment_throws_when_response_is_missing_price_amount(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response([
                'payment_id' => '1', 'pay_address' => 'addr',
                'pay_amount' => 0.001,
            ], 201),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->createPayment(
            priceAmountUsd: 50,
            payCurrency: 'btc',
            orderId: 'REF-NOPRICEAMOUNT',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );
    }

    /**
     * A present-but-zero pay_amount is a DIFFERENT failure from an absent
     * one (see the createPayment() docblock) — isset() treats 0 as present,
     * so only the dedicated positivity check catches this, not the
     * required-fields guard above.
     */
    public function test_create_payment_throws_when_pay_amount_is_zero(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response([
                'payment_id' => '1', 'pay_address' => 'addr',
                'pay_amount' => 0, 'price_amount' => 50,
            ], 201),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->createPayment(
            priceAmountUsd: 50,
            payCurrency: 'btc',
            orderId: 'REF-ZEROPAYAMOUNT',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );
    }

    public function test_create_payment_throws_when_price_amount_is_zero(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response([
                'payment_id' => '1', 'pay_address' => 'addr',
                'pay_amount' => 0.001, 'price_amount' => 0,
            ], 201),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->createPayment(
            priceAmountUsd: 50,
            payCurrency: 'btc',
            orderId: 'REF-ZEROPRICEAMOUNT',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );
    }

    public function test_create_payment_throws_when_response_is_missing_pay_address(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response([
                'payment_id' => '5745459419',
            ], 201),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->createPayment(
            priceAmountUsd: 50,
            payCurrency: 'btc',
            orderId: 'REF-NOADDR',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );
    }

    public function test_create_payment_throws_when_response_is_missing_payment_id(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response([
                'pay_address' => '3EZ2uTdVDAMFXTfc6uLDDKR6o8qKBZXVkj',
            ], 201),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->createPayment(
            priceAmountUsd: 50,
            payCurrency: 'btc',
            orderId: 'REF-NOID',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );
    }

    public function test_create_payment_throws_on_401(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response(['message' => 'Invalid API key'], 401),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-bad-key');

        $this->expectException(\RuntimeException::class);

        $service->createPayment(
            priceAmountUsd: 50,
            payCurrency: 'btc',
            orderId: 'REF-401TEST',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );
    }

    public function test_create_payment_throws_on_non_json_body(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment' => Http::response('<html>502 Bad Gateway</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->createPayment(
            priceAmountUsd: 50,
            payCurrency: 'btc',
            orderId: 'REF-NONJSON',
            ipnCallbackUrl: 'https://deraauth.com/webhooks/nowpayments',
        );
    }

    /**
     * minimumPaymentAmount() — GET /v1/min-amount. The happy-path fixture
     * mirrors the documented response shape (nowpayments-endpoints.md #3)
     * field for field.
     */
    public function test_minimum_payment_amount_maps_the_documented_response(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/min-amount*' => Http::response([
                'currency_from' => 'btc',
                'currency_to' => 'usdttrc20',
                'min_amount' => 0.0002,
                'fiat_equivalent' => 15.32,
            ]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $dto = $service->minimumPaymentAmount('btc');

        $this->assertSame('btc', $dto->currencyFrom);
        $this->assertSame('usdttrc20', $dto->currencyTo);
        $this->assertSame(0.0002, $dto->minAmount);
        $this->assertSame(15.32, $dto->fiatEquivalent);
    }

    /**
     * currency_to (the settlement coin) and fiat_equivalent (the USD floor
     * we compare against) are deliberately different values — a future edit
     * must not collapse them back into the same string.
     */
    public function test_minimum_payment_amount_sends_the_correct_currency_pair_and_rate_flags(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/min-amount*' => Http::response([
                'currency_from' => 'ltc', 'currency_to' => 'usdttrc20',
                'min_amount' => 0.05, 'fiat_equivalent' => 15,
            ]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $service->minimumPaymentAmount('ltc');

        Http::assertSent(function ($request) {
            return $request['currency_from'] === 'ltc'
                && $request['currency_to'] === 'usdttrc20'
                && $request['fiat_equivalent'] === 'usd'
                && $request['is_fixed_rate'] === 'True'
                && $request['is_fee_paid_by_user'] === 'True';
        });
    }

    /**
     * currency_to must come from config('services.nowpayments.settlement_currency')
     * (via the constructor), not a hardcoded string — proven by overriding it
     * and asserting the override, not the default, appears on the wire.
     */
    public function test_minimum_payment_amount_uses_the_configured_settlement_currency_not_a_hardcoded_value(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/min-amount*' => Http::response([
                'currency_from' => 'ltc', 'currency_to' => 'usdcerc20',
                'min_amount' => 5, 'fiat_equivalent' => 15,
            ]),
        ]);

        $service = new NowPaymentsService(
            ipnSecret: self::SECRET,
            apiKey: 'a-valid-key',
            settlementCurrency: 'usdcerc20',
        );

        $service->minimumPaymentAmount('ltc');

        Http::assertSent(function ($request) {
            return $request['currency_from'] === 'ltc'
                && $request['currency_to'] === 'usdcerc20';
        });
    }

    public function test_minimum_payment_amount_throws_when_min_amount_is_missing(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/min-amount*' => Http::response([
                'currency_from' => 'btc', 'currency_to' => 'usd',
                'fiat_equivalent' => 15.32,
            ]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->minimumPaymentAmount('btc');
    }

    public function test_minimum_payment_amount_throws_when_fiat_equivalent_is_missing(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/min-amount*' => Http::response([
                'currency_from' => 'btc', 'currency_to' => 'usd',
                'min_amount' => 0.0002,
            ]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->minimumPaymentAmount('btc');
    }

    public function test_minimum_payment_amount_throws_on_non_json_body(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/min-amount*' => Http::response('<html>502 Bad Gateway</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->minimumPaymentAmount('btc');
    }

    public function test_minimum_payment_amount_throws_on_401(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/min-amount*' => Http::response(['message' => 'Invalid API key'], 401),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-bad-key');

        $this->expectException(\RuntimeException::class);

        $service->minimumPaymentAmount('btc');
    }

    public function test_minimum_payment_amount_throws_when_min_amount_is_zero(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/min-amount*' => Http::response([
                'currency_from' => 'btc', 'currency_to' => 'usd',
                'min_amount' => 0, 'fiat_equivalent' => 15.32,
            ]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->minimumPaymentAmount('btc');
    }

    public function test_minimum_payment_amount_throws_when_fiat_equivalent_is_negative(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/min-amount*' => Http::response([
                'currency_from' => 'btc', 'currency_to' => 'usd',
                'min_amount' => 0.0002, 'fiat_equivalent' => -1,
            ]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->minimumPaymentAmount('btc');
    }

    public function test_available_currencies_returns_the_ticker_array(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/currencies*' => Http::response([
                'currencies' => ['btc', 'eth', 'usdttrc20'],
            ]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->assertSame(['btc', 'eth', 'usdttrc20'], $service->availableCurrencies());
    }

    /**
     * The LIVE API (confirmed against the real account with fixed_rate=true)
     * returns an array of {currency, min_amount, max_amount} objects, NOT
     * the flat string array the reference doc describes — this pins that
     * shape and proves min_amount/max_amount are discarded, not smuggled
     * into the return value.
     */
    public function test_available_currencies_extracts_currency_from_object_shaped_entries(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/currencies*' => Http::response([
                'currencies' => [
                    ['currency' => 'btc', 'min_amount' => 0.0002, 'max_amount' => 10],
                    ['currency' => 'eth', 'min_amount' => 0.01, 'max_amount' => 500],
                ],
            ]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->assertSame(['btc', 'eth'], $service->availableCurrencies());
    }

    public function test_available_currencies_throws_when_an_entry_is_neither_string_nor_currency_object(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/currencies*' => Http::response([
                'currencies' => [['min_amount' => 0.0002, 'max_amount' => 10]],
            ]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->availableCurrencies();
    }

    /**
     * fixed_rate must NOT be sent — not because it was ever shown to cause
     * an empty currencies list (the bare call with no params also came
     * back empty on 30 July 2026), but because it's undocumented in
     * practice and adds a variable to an already-unreliable endpoint. See
     * the method's docblock.
     */
    public function test_available_currencies_sends_no_fixed_rate_param(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/currencies*' => Http::response([
                'currencies' => ['btc'],
            ]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $service->availableCurrencies();

        Http::assertSent(fn ($request) => ! isset($request['fixed_rate']));
    }

    public function test_available_currencies_throws_when_currencies_key_is_missing(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/currencies*' => Http::response(['message' => 'ok']),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->availableCurrencies();
    }

    public function test_available_currencies_throws_when_currencies_is_an_empty_array(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/currencies*' => Http::response(['currencies' => []]),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->availableCurrencies();
    }

    public function test_available_currencies_throws_on_non_json_body(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/currencies*' => Http::response('<html>502 Bad Gateway</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->availableCurrencies();
    }

    public function test_available_currencies_throws_on_401(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/currencies*' => Http::response(['message' => 'Invalid API key'], 401),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-bad-key');

        $this->expectException(\RuntimeException::class);

        $service->availableCurrencies();
    }

    /**
     * getPaymentStatus() — GET /v1/payment/{payment_id}. The happy-path
     * fixture mirrors the same documented payment shape used elsewhere in
     * this file for the IPN webhook body (RAW_BODY above), since
     * GET /v1/payment/{id} and the IPN payload share the same field set.
     */
    public function test_get_payment_status_maps_every_documented_field_onto_the_dto(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'parent_payment_id' => '987654321',
                'payment_status' => 'finished',
                'pay_address' => 'address',
                'price_amount' => 1,
                'price_currency' => 'usd',
                'pay_amount' => 15,
                'actually_paid' => 15,
                'pay_currency' => 'trx',
                'order_id' => 'REF-STATUSTEST',
                'purchase_id' => '123456789',
            ], 200),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $dto = $service->getPaymentStatus('123456789');

        $this->assertSame('123456789', $dto->paymentId);
        $this->assertSame('finished', $dto->paymentStatus);
        $this->assertSame(1.0, $dto->priceAmount);
        $this->assertSame('usd', $dto->priceCurrency);
        $this->assertSame(15.0, $dto->payAmount);
        $this->assertSame(15.0, $dto->actuallyPaid);
        $this->assertSame('trx', $dto->payCurrency);
        $this->assertSame('REF-STATUSTEST', $dto->orderId);
        $this->assertSame('987654321', $dto->parentPaymentId);
    }

    public function test_get_payment_status_requests_the_correct_url_and_header(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment/555' => Http::response([
                'payment_id' => '555',
                'payment_status' => 'waiting',
                'price_amount' => 50,
            ], 200),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $service->getPaymentStatus('555');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.nowpayments.io/v1/payment/555'
                && $request->hasHeader('x-api-key', 'a-valid-key');
        });
    }

    public function test_get_payment_status_throws_when_response_is_missing_payment_status(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment/123' => Http::response([
                'payment_id' => '123',
                'price_amount' => 50,
            ], 200),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->getPaymentStatus('123');
    }

    public function test_get_payment_status_throws_when_response_is_missing_price_amount(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment/123' => Http::response([
                'payment_id' => '123',
                'payment_status' => 'waiting',
            ], 200),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->getPaymentStatus('123');
    }

    public function test_get_payment_status_throws_when_response_is_missing_payment_id(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment/123' => Http::response([
                'payment_status' => 'waiting',
                'price_amount' => 50,
            ], 200),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->getPaymentStatus('123');
    }

    /**
     * A present-but-zero price_amount is a DIFFERENT failure from an absent
     * one (see createPayment()'s equivalent guard) — isset() treats 0 as
     * present, so only the dedicated positivity check catches this.
     */
    public function test_get_payment_status_throws_when_price_amount_is_zero(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment/123' => Http::response([
                'payment_id' => '123',
                'payment_status' => 'waiting',
                'price_amount' => 0,
            ], 200),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->getPaymentStatus('123');
    }

    public function test_get_payment_status_throws_when_price_amount_is_negative(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment/123' => Http::response([
                'payment_id' => '123',
                'payment_status' => 'waiting',
                'price_amount' => -5,
            ], 200),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->getPaymentStatus('123');
    }

    /**
     * The response's payment_id must match what was requested — a mismatch
     * (e.g. a proxy/cache serving the wrong body) must never be mistaken
     * for a valid status for the payment we asked about.
     */
    public function test_get_payment_status_throws_when_response_payment_id_does_not_match_the_requested_one(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment/123' => Http::response([
                'payment_id' => '999',
                'payment_status' => 'waiting',
                'price_amount' => 50,
            ], 200),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->getPaymentStatus('123');
    }

    public function test_get_payment_status_throws_on_401(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment/123' => Http::response(['message' => 'Invalid API key'], 401),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-bad-key');

        $this->expectException(\RuntimeException::class);

        $service->getPaymentStatus('123');
    }

    public function test_get_payment_status_throws_on_non_json_body(): void
    {
        Http::fake([
            'api.nowpayments.io/v1/payment/123' => Http::response('<html>502 Bad Gateway</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $service = new NowPaymentsService(ipnSecret: self::SECRET, apiKey: 'a-valid-key');

        $this->expectException(\RuntimeException::class);

        $service->getPaymentStatus('123');
    }
}
