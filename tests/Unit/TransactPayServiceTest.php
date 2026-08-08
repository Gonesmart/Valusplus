<?php

namespace Tests\Unit;

use App\Models\Setting;
use App\Models\User;
use App\Services\PaymentGateways\TransactPayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use phpseclib3\Crypt\RSA;
use phpseclib3\Math\BigInteger;
use RuntimeException;
use Tests\TestCase;

class TransactPayServiceTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://payment-api-service.transactpay.ai';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.transactpay.base_url' => self::BASE,
            'services.transactpay.public_key' => 'PUBKEY',
            'services.transactpay.secret_key' => 'SECRETKEY',
            'services.transactpay.encrypt_orders' => false,
        ]);
    }

    public function test_create_order_sends_expected_body_and_returns_data(): void
    {
        // Mirrors the real sandbox create response: data.order.reference present.
        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/create' => Http::response([
                'status' => 'success', 'statusCode' => '01', 'message' => 'Created order successfully',
                'data' => ['order' => ['reference' => 'REF123', 'statusId' => 1, 'status' => 'Initiated']],
            ]),
        ]);

        $user = User::factory()->create(['name' => 'Ada Nwosu', 'email' => 'ada@example.com', 'phone' => '08012345678']);

        $data = (new TransactPayService)->createOrder($user, 5000.0, 'REF123', 'https://deraauth.com/wallet/callback');

        $this->assertSame('REF123', $data['order']['reference']);

        Http::assertSent(function ($request) {
            return $request->hasHeader('api-key', 'PUBKEY')
                && $request['order']['amount'] === 5000.0
                && $request['order']['reference'] === 'REF123'
                && $request['order']['currency'] === 'NGN'
                && $request['payment']['RedirectUrl'] === 'https://deraauth.com/wallet/callback'
                && $request['customer']['email'] === 'ada@example.com'
                // The customer mobile must be present in the create-order body.
                && $request['customer']['mobile'] === '08012345678';
        });
    }

    public function test_create_order_throws_when_gateway_reports_failure(): void
    {
        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/create' => Http::response([
                'status' => false,
                'message' => 'Invalid amount',
            ], 400),
        ]);

        $user = User::factory()->create(['phone' => '08012345678']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid amount');

        (new TransactPayService)->createOrder($user, 5000.0, 'REF', 'https://deraauth.com/cb');
    }

    public function test_create_order_surfaces_gateway_message_when_success_envelope_has_no_order(): void
    {
        // The staging failure mode: a success/"01" envelope but no order block
        // (so the order was never really created). createOrder must throw the
        // gateway's own message HERE, not proceed to a doomed pay step.
        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/create' => Http::response([
                'status' => 'success', 'statusCode' => '01',
                'message' => 'The Mobile field is required',
                'data' => null,
            ]),
        ]);

        $user = User::factory()->create(['phone' => '08012345678']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The Mobile field is required');

        (new TransactPayService)->createOrder($user, 5000.0, 'REF', 'https://back');
    }

    public function test_create_order_flags_a_gateway_customer_stored_with_empty_mobile(): void
    {
        // TransactPay echoes back the customer with an EMPTY mobile (its record
        // was created without one and dedupes by email) even though we send a
        // real mobile — createOrder must fail clearly, not proceed to a pay step
        // that would report the opaque "Mobile field is required".
        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/create' => Http::response([
                'status' => 'success', 'statusCode' => '01', 'message' => 'Created order successfully',
                'data' => [
                    'order' => ['reference' => 'REF', 'statusId' => 1],
                    'customer' => ['email' => 'admin@deraauth.com', 'mobile' => ''],
                ],
            ]),
        ]);

        $user = User::factory()->create(['email' => 'admin@deraauth.com', 'phone' => '08030000000']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/no mobile on file/i');

        (new TransactPayService)->createOrder($user, 5000.0, 'REF', 'https://x/cb');
    }

    public function test_verify_order_parses_status_id(): void
    {
        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/verify' => Http::response([
                'status' => true,
                'data' => ['order' => [
                    'statusId' => 5,
                    'status' => 'Successful',
                    'reference' => 'REF123',
                    'amount' => 5000,
                    'currency' => 'NGN',
                ]],
            ]),
        ]);

        $verification = (new TransactPayService)->verifyOrder('REF123');

        $this->assertTrue($verification->isSuccessful());
        $this->assertSame(5, $verification->statusId);
        $this->assertSame(5000.0, $verification->amount);

        Http::assertSent(fn ($request) => $request->hasHeader('api-key', 'SECRETKEY')
            && $request['reference'] === 'REF123');
    }

    /**
     * Regression: verify is a secret-key request with a PLAINTEXT body and must
     * NOT be RSA-encrypted even when encryption is enabled for create/pay.
     * Sending it encrypted made TransactPay reject it ("Reference field is required").
     */
    public function test_verify_order_is_never_encrypted_even_when_encryption_enabled(): void
    {
        config([
            'services.transactpay.encrypt_orders' => true,
            'services.transactpay.encryption_key' => base64_encode('2048!<RSAKeyValue><Modulus>x</Modulus><Exponent>AQAB</Exponent></RSAKeyValue>'),
        ]);

        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/verify' => Http::response([
                'status' => 'success', 'statusCode' => '01',
                'data' => ['order' => ['statusId' => 2, 'status' => 'Pending', 'reference' => 'REF123']],
            ]),
        ]);

        (new TransactPayService)->verifyOrder('REF123');

        Http::assertSent(function ($request) {
            // Plaintext reference present, no encrypted envelope, no RSA header.
            return $request['reference'] === 'REF123'
                && ! array_key_exists('data', $request->data())
                && ! $request->hasHeader('encryption');
        });
    }

    public function test_verify_order_reports_failed_status(): void
    {
        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/verify' => Http::response([
                'status' => true,
                'data' => ['order' => ['statusId' => 4, 'status' => 'Failed', 'reference' => 'REF']],
            ]),
        ]);

        $verification = (new TransactPayService)->verifyOrder('REF');

        $this->assertFalse($verification->isSuccessful());
        $this->assertTrue($verification->isFailed());
    }

    /**
     * Full encryption path: build a keypair, format the public key exactly as
     * TransactPay's dashboard does (base64 of "2048!<RSAKeyValue>…" with base64
     * Modulus + Exponent), run createOrder with encryption enabled, and confirm
     * the {"data": …} envelope decrypts back to the original payload. Keygen and
     * decrypt both use phpseclib (no openssl.cnf dependency). A small payload +
     * a short redirect URL keep the plaintext within the 2048-bit PKCS1 limit;
     * the real key is 4096-bit with plenty of headroom.
     */
    public function test_create_order_sends_rsa_encrypted_envelope_when_enabled(): void
    {
        $private = RSA::createKey(2048)->withPadding(RSA::ENCRYPTION_PKCS1);
        /** @var array{e: BigInteger, n: BigInteger} $raw */
        $raw = $private->getPublicKey()->toString('Raw');

        $xml = '<RSAKeyValue><Modulus>'.base64_encode($raw['n']->toBytes())
            .'</Modulus><Exponent>'.base64_encode($raw['e']->toBytes()).'</Exponent></RSAKeyValue>';
        $encryptionKey = base64_encode('2048!'.$xml);

        config([
            'services.transactpay.encryption_key' => $encryptionKey,
            'services.transactpay.encrypt_orders' => true,
        ]);

        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/create' => Http::response([
                'status' => true,
                'data' => ['order' => ['reference' => 'R', 'statusId' => 1]],
            ]),
        ]);

        $user = User::factory()->create(['name' => 'A B', 'email' => 'a@b.co', 'phone' => '08012345678']);

        (new TransactPayService)->createOrder($user, 50.0, 'R', 'http://x/cb');

        Http::assertSent(function ($request) use ($private) {
            // The body must be the encrypted envelope, not plaintext order fields.
            $this->assertArrayHasKey('data', $request->data());
            $this->assertArrayNotHasKey('order', $request->data());
            $this->assertTrue($request->hasHeader('encryption', 'RSA'));

            $decrypted = $private->decrypt(base64_decode($request['data']));
            $payload = json_decode($decrypted, true);

            return $payload['order']['reference'] === 'R'
                && (float) $payload['order']['amount'] === 50.0
                && $payload['customer']['email'] === 'a@b.co';
        });
    }

    public function test_create_payment_link_sends_expected_body_and_returns_data(): void
    {
        // Mirrors the docs' sample response for POST /payment/create.
        Http::fake([
            'payment-api-service.transactpay.ai/payment/create' => Http::response([
                'isSuccess' => true,
                'message' => 'Order created successfully, please proceed to url',
                'redirectUrl' => 'https://payment-link.transactpay.ai/payment/checkout/REF123',
                'orderId' => 799866,
            ]),
        ]);

        $user = User::factory()->create(['name' => 'Ada Nwosu', 'email' => 'ada@example.com', 'phone' => '08012345678']);

        $data = (new TransactPayService)->createPaymentLink($user, 5000.0, 'REF123', 'https://deraauth.com/wallet/callback');

        $this->assertSame('https://payment-link.transactpay.ai/payment/checkout/REF123', $data['redirectUrl']);
        $this->assertSame(799866, $data['orderId']);

        Http::assertSent(function ($request) {
            return $request->hasHeader('api-key', 'PUBKEY')
                && $request['order']['amount'] === 5000.0
                && $request['order']['reference'] === 'REF123'
                && $request['order']['currency'] === 'NGN'
                && $request['payment']['RedirectUrl'] === 'https://deraauth.com/wallet/callback'
                && $request['customer']['email'] === 'ada@example.com'
                && $request['customer']['mobile'] === '08012345678';
        });
    }

    /**
     * The success envelope for this endpoint is `isSuccess: true/false`, not
     * the `status`/`statusCode` shape createOrder()/verifyOrder() use — this
     * proves createPaymentLink() checks the right field, not the old one.
     */
    public function test_create_payment_link_throws_when_gateway_reports_failure(): void
    {
        Http::fake([
            'payment-api-service.transactpay.ai/payment/create' => Http::response([
                'isSuccess' => false,
                'message' => 'Invalid amount',
            ], 400),
        ]);

        $user = User::factory()->create(['phone' => '08012345678']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid amount');

        (new TransactPayService)->createPaymentLink($user, 5000.0, 'REF', 'https://deraauth.com/cb');
    }

    public function test_create_payment_link_requires_a_mobile_on_the_user(): void
    {
        $user = User::factory()->create(['phone' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/requires a phone\/mobile/i');

        (new TransactPayService)->createPaymentLink($user, 5000.0, 'REF', 'https://back');
    }

    /**
     * Same encryption path as test_create_order_sends_rsa_encrypted_envelope_when_enabled,
     * proving OUR code takes the encrypted branch for this endpoint when the
     * flag is on. This does not confirm TransactPay's gateway actually wants
     * it encrypted (see the RSA-inference caveat on createPaymentLink()'s
     * docblock) — only that our implementation is internally consistent with
     * the same assumption already applied to createOrder()/payWithBankTransfer().
     */
    public function test_create_payment_link_sends_rsa_encrypted_envelope_when_enabled(): void
    {
        $private = RSA::createKey(2048)->withPadding(RSA::ENCRYPTION_PKCS1);
        /** @var array{e: BigInteger, n: BigInteger} $raw */
        $raw = $private->getPublicKey()->toString('Raw');

        $xml = '<RSAKeyValue><Modulus>'.base64_encode($raw['n']->toBytes())
            .'</Modulus><Exponent>'.base64_encode($raw['e']->toBytes()).'</Exponent></RSAKeyValue>';
        $encryptionKey = base64_encode('2048!'.$xml);

        config([
            'services.transactpay.encryption_key' => $encryptionKey,
            'services.transactpay.encrypt_orders' => true,
        ]);

        Http::fake([
            'payment-api-service.transactpay.ai/payment/create' => Http::response([
                'isSuccess' => true,
                'redirectUrl' => 'https://payment-link.transactpay.ai/payment/checkout/R',
                'orderId' => 1,
            ]),
        ]);

        $user = User::factory()->create(['name' => 'A B', 'email' => 'a@b.co', 'phone' => '08012345678']);

        (new TransactPayService)->createPaymentLink($user, 50.0, 'R', 'http://x/cb');

        Http::assertSent(function ($request) use ($private) {
            $this->assertArrayHasKey('data', $request->data());
            $this->assertArrayNotHasKey('order', $request->data());
            $this->assertTrue($request->hasHeader('encryption', 'RSA'));

            $decrypted = $private->decrypt(base64_decode($request['data']));
            $payload = json_decode($decrypted, true);

            return $payload['order']['reference'] === 'R'
                && (float) $payload['order']['amount'] === 50.0
                && $payload['customer']['email'] === 'a@b.co';
        });
    }

    /**
     * createOrder() already guards the equivalent case (success envelope, no
     * data.order.reference) — this is the same lesson applied here: an
     * isSuccess: true body without a redirectUrl leaves the caller nothing
     * to redirect to, so it must fail loudly at this call, not later.
     */
    public function test_create_payment_link_throws_when_success_envelope_has_no_redirect_url(): void
    {
        Http::fake([
            'payment-api-service.transactpay.ai/payment/create' => Http::response([
                'isSuccess' => true,
                'message' => 'Order created successfully, please proceed to url',
            ]),
        ]);

        $user = User::factory()->create(['phone' => '08012345678']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Order created successfully, please proceed to url');

        (new TransactPayService)->createPaymentLink($user, 5000.0, 'REF', 'https://deraauth.com/cb');
    }

    /**
     * test_create_payment_link_throws_when_gateway_reports_failure fakes
     * isSuccess: false with no status/statusCode at all — that body also
     * fails the legacy isSuccess() helper's check, so it can't tell the two
     * checks apart. This body is the one shape where they disagree: the
     * legacy helper reads it as success (status: 'success', statusCode:
     * '01'), the correct isSuccess-field check reads it as failure. If
     * createPaymentLink() is ever refactored to reuse isSuccess(), this is
     * the test that goes red.
     */
    public function test_create_payment_link_ignores_the_legacy_status_envelope(): void
    {
        Http::fake([
            'payment-api-service.transactpay.ai/payment/create' => Http::response([
                'isSuccess' => false,
                'status' => 'success',
                'statusCode' => '01',
                'message' => 'Legacy envelope must not be trusted',
            ]),
        ]);

        $user = User::factory()->create(['phone' => '08012345678']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Legacy envelope must not be trusted');

        (new TransactPayService)->createPaymentLink($user, 5000.0, 'REF', 'https://deraauth.com/cb');
    }

    /**
     * testConnection() reuses secretHeaders()/post() exactly like
     * verifyOrder() — a 404 "reference not found" on a deliberately fake
     * reference still means the key authenticated fine.
     */
    public function test_test_connection_returns_true_when_key_authenticates(): void
    {
        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/verify' => Http::response([
                'error' => ['code' => 404, 'message' => 'Not Found'],
            ], 404),
        ]);

        $this->assertTrue((new TransactPayService)->testConnection());

        Http::assertSent(fn ($request) => $request->hasHeader('api-key', 'SECRETKEY')
            && str_starts_with($request['reference'], 'CONNECTION-TEST-'));
    }

    public function test_test_connection_returns_false_on_401(): void
    {
        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/verify' => Http::response([
                'status' => 'failed', 'statusCode' => '401', 'message' => 'Invalid SECRET key. Please check and try again',
            ], 401),
        ]);

        $this->assertFalse((new TransactPayService)->testConnection());
    }

    /**
     * Proves the admin-Settings wiring actually works, not just that it
     * still passes when no Setting is stored: a Setting-encrypted key must
     * win over config() on the real outgoing request.
     */
    public function test_setting_stored_secret_key_wins_over_config_on_outgoing_request(): void
    {
        Setting::setSecret('transactpay_secret_key', 'FROM-SETTING');

        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/verify' => Http::response([
                'status' => true,
                'data' => ['order' => ['statusId' => 5, 'status' => 'Successful', 'reference' => 'REF']],
            ]),
        ]);

        (new TransactPayService)->verifyOrder('REF');

        Http::assertSent(fn ($request) => $request->hasHeader('api-key', 'FROM-SETTING'));
    }

    /**
     * `Setting::getSecret() ?: config(...)` is deliberate (not `??`): a
     * decrypted secret that is the empty string is falsy, so it MUST fall
     * through to config() too, not resolve to an empty live key. This is
     * the live money path — a future refactor to `??` would silently break
     * it, which is exactly what this test guards against.
     */
    public function test_empty_string_stored_secret_falls_through_to_config(): void
    {
        Setting::setSecret('transactpay_secret_key', '');

        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/verify' => Http::response([
                'status' => true,
                'data' => ['order' => ['statusId' => 5, 'status' => 'Successful', 'reference' => 'REF']],
            ]),
        ]);

        (new TransactPayService)->verifyOrder('REF');

        Http::assertSent(fn ($request) => $request->hasHeader('api-key', 'SECRETKEY'));
    }

    /**
     * Mirrors test_setting_stored_secret_key_wins_over_config_on_outgoing_request,
     * but for the encryption key: proves the Setting-first branch of
     * resolvedEncryptionKey() actually reaches the live RSA-encryption path
     * (loadEncryptionKey() -> encrypt()), not just that the method exists.
     * Two DIFFERENT keypairs are used — Setting-stored vs. config-set — so a
     * ciphertext that decrypts cleanly with the Setting keypair's private key
     * is only possible if resolvedEncryptionKey() picked the Setting value.
     */
    public function test_setting_stored_encryption_key_wins_over_config_for_rsa_encryption(): void
    {
        $settingPrivate = RSA::createKey(2048)->withPadding(RSA::ENCRYPTION_PKCS1);
        /** @var array{e: BigInteger, n: BigInteger} $settingRaw */
        $settingRaw = $settingPrivate->getPublicKey()->toString('Raw');
        $settingXml = '<RSAKeyValue><Modulus>'.base64_encode($settingRaw['n']->toBytes())
            .'</Modulus><Exponent>'.base64_encode($settingRaw['e']->toBytes()).'</Exponent></RSAKeyValue>';
        $settingEncryptionKey = base64_encode('2048!'.$settingXml);

        // A DIFFERENT keypair set via config() — if resolvedEncryptionKey() picked
        // this one instead, the ciphertext would only decrypt with ITS private key.
        $configPrivate = RSA::createKey(2048)->withPadding(RSA::ENCRYPTION_PKCS1);
        /** @var array{e: BigInteger, n: BigInteger} $configRaw */
        $configRaw = $configPrivate->getPublicKey()->toString('Raw');
        $configXml = '<RSAKeyValue><Modulus>'.base64_encode($configRaw['n']->toBytes())
            .'</Modulus><Exponent>'.base64_encode($configRaw['e']->toBytes()).'</Exponent></RSAKeyValue>';
        $configEncryptionKey = base64_encode('2048!'.$configXml);

        config([
            'services.transactpay.encryption_key' => $configEncryptionKey,
            'services.transactpay.encrypt_orders' => true,
        ]);
        Setting::setSecret('transactpay_encryption_key', $settingEncryptionKey);

        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/create' => Http::response([
                'status' => true,
                'data' => ['order' => ['reference' => 'R', 'statusId' => 1]],
            ]),
        ]);

        $user = User::factory()->create(['name' => 'A B', 'email' => 'a@b.co', 'phone' => '08012345678']);

        (new TransactPayService)->createOrder($user, 50.0, 'R', 'http://x/cb');

        Http::assertSent(function ($request) use ($settingPrivate) {
            $decrypted = $settingPrivate->decrypt(base64_decode($request['data']));
            $payload = json_decode($decrypted, true);

            return $payload['order']['reference'] === 'R'
                && (float) $payload['order']['amount'] === 50.0
                && $payload['customer']['email'] === 'a@b.co';
        });
    }
}
