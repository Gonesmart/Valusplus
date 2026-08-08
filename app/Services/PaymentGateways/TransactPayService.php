<?php

namespace App\Services\PaymentGateways;

use App\DataTransferObjects\TransactPayVerification;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Crypt\RSA;
use phpseclib3\Crypt\RSA\PublicKey;
use phpseclib3\Math\BigInteger;
use RuntimeException;

/**
 * Thin client over the TransactPay REST API. Two operations matter for the
 * deposit flow:
 *  - createOrder(): start a hosted-checkout payment, returns the redirect URL.
 *  - verifyOrder(): the ONLY trustworthy signal that a payment succeeded.
 *    TransactPay webhooks carry no signature/HMAC, so the webhook is treated
 *    as a trigger and this server-side call is what actually confirms money.
 *
 * All keys are read from config (server-side only). TransactPay has a real
 * sandbox — build/test against it before any live key is used.
 */
class TransactPayService
{
    private readonly string $baseUrl;

    public function __construct(?string $baseUrl = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? (string) config('services.transactpay.base_url'), '/');
    }

    /**
     * Create a payment order (hosted checkout). Returns the raw `data` block,
     * which includes the reference and the checkout/redirect URL the user is
     * sent to.
     *
     * @return array<string, mixed>
     */
    public function createOrder(User $user, float $amountNgn, string $reference, string $redirectUrl): array
    {
        [$firstName, $lastName] = $this->splitName($user->name);

        // TransactPay rejects an empty customer mobile with "The Mobile field is
        // required". Fail fast here with a clear, attributable error instead of
        // letting that cryptic gateway message surface downstream at the pay step
        // — and so a stale deploy is obvious (if the gateway's message still
        // appears, this newer code isn't the code actually running).
        $mobile = trim((string) ($user->phone ?? ''));
        if ($mobile === '') {
            throw new RuntimeException("TransactPay order for user {$user->id} requires a phone/mobile, but none is set.");
        }

        $payload = [
            'customer' => [
                'firstname' => $firstName,
                'lastname' => $lastName,
                'mobile' => $mobile,
                'country' => 'NG',
                'email' => $user->email,
            ],
            'order' => [
                'amount' => $amountNgn,
                'reference' => $reference,
                'description' => 'Wallet funding',
                'currency' => 'NGN',
            ],
            'payment' => [
                'RedirectUrl' => $redirectUrl,
            ],
        ];

        $response = $this->post('/payment/order/create', $payload, $this->publicHeaders());
        $body = $response->json() ?? [];

        if (! $this->isSuccess($body)) {
            throw new RuntimeException($body['message'] ?? 'TransactPay order creation failed.');
        }

        // A genuine create returns the order block (data.order.reference). If a
        // success-looking envelope comes back WITHOUT one, the order wasn't
        // really created — surface the gateway's own message HERE (at create)
        // instead of failing opaquely later at the pay step with "Mobile field
        // is required". This is exactly the staging failure mode.
        $data = $body['data'] ?? [];
        if (empty($data['order']['reference'])) {
            throw new RuntimeException($body['message'] ?? 'TransactPay create returned a success envelope but no order.');
        }

        // TransactPay dedupes customers by email and permanently keeps the FIRST
        // order's mobile. If it echoes back an empty customer.mobile while we sent
        // a real one, this email's gateway record was first created WITHOUT a
        // mobile (e.g. before a phone was required) and is now stuck — the pay
        // step would then fail opaquely with "The Mobile field is required".
        // Surface it clearly here instead.
        if (isset($data['customer']) && $mobile !== '' && trim((string) ($data['customer']['mobile'] ?? '')) === '') {
            throw new RuntimeException(
                "TransactPay has no mobile on file for {$user->email} — its gateway customer record was created without one (before a phone was set) and it ignores the mobile we now send. This account can't fund by bank transfer; use one whose first deposit included a phone."
            );
        }

        return $data;
    }

    /**
     * Step 2 of the flow: pay a created order via bank transfer. Returns the
     * `data` block, which carries the dynamic account number / bank the user
     * must transfer into. A successful response here does NOT mean the money
     * arrived — that's confirmed later by verifyOrder + the webhook.
     *
     * @return array<string, mixed>
     */
    public function payWithBankTransfer(string $reference): array
    {
        $payload = [
            'reference' => $reference,
            'paymentoption' => 'bank-transfer',
            'country' => 'NG',
            'BankTransfer' => (object) [],
        ];

        $response = $this->post('/payment/order/pay', $payload, $this->publicHeaders());
        $body = $response->json() ?? [];

        if (! $this->isSuccess($body)) {
            throw new RuntimeException($body['message'] ?? 'TransactPay bank-transfer payment failed.');
        }

        return $body['data'] ?? [];
    }

    /**
     * Hosted checkout: a single call that replaces createOrder() +
     * payWithBankTransfer() for this flow, returning a redirect URL the
     * customer is sent to. verifyOrder() remains the trust anchor either way
     * — this only changes how the customer gets to a payment page.
     *
     * The success envelope here is `isSuccess: true/false`, NOT the
     * `status`/`statusCode` shape every other endpoint in this class uses —
     * the private isSuccess() helper is deliberately not reused. A body with
     * `isSuccess: false` but a legacy-shaped `status: 'success'`/`statusCode:
     * '01'` MUST still be treated as a failure here.
     *
     * RSA encryption on this call is CONFIRMED, not inferred: a live sandbox
     * call on 1 Aug 2026 sent the encrypted {"data": ...} envelope to
     * /payment/create and TransactPay returned a working checkout link, which
     * a test payment then completed and credited end-to-end.
     *
     * @return array<string, mixed>
     */
    public function createPaymentLink(User $user, float $amountNgn, string $reference, string $redirectUrl): array
    {
        [$firstName, $lastName] = $this->splitName($user->name);

        $mobile = trim((string) ($user->phone ?? ''));
        if ($mobile === '') {
            throw new RuntimeException("TransactPay payment link for user {$user->id} requires a phone/mobile, but none is set.");
        }

        $payload = [
            'customer' => [
                'firstname' => $firstName,
                'lastname' => $lastName,
                'mobile' => $mobile,
                'country' => 'NG',
                'email' => $user->email,
            ],
            'order' => [
                'amount' => $amountNgn,
                'reference' => $reference,
                'description' => 'Wallet funding',
                'currency' => 'NGN',
            ],
            'payment' => [
                'RedirectUrl' => $redirectUrl,
            ],
        ];

        $response = $this->post('/payment/create', $payload, $this->publicHeaders());
        $body = $response->json() ?? [];

        if (($body['isSuccess'] ?? false) !== true) {
            throw new RuntimeException($body['message'] ?? 'TransactPay payment link creation failed.');
        }

        // A genuine payment link always carries the checkout URL. A success-looking
        // envelope without one means no link was created — surface the gateway's own
        // message HERE rather than returning a body the controller can't redirect to.
        if (empty($body['redirectUrl'])) {
            throw new RuntimeException($body['message'] ?? 'TransactPay returned a success envelope but no redirect URL.');
        }

        return $body;
    }

    /**
     * Server-side confirmation of a payment. This is the trust anchor — the
     * webhook payload is never believed on its own.
     */
    public function verifyOrder(string $reference): TransactPayVerification
    {
        // Verify is a secret-key request with a PLAINTEXT body — it is NOT
        // encrypted (only the public-key create/pay requests are). Sending it
        // encrypted makes TransactPay report "The Reference field is required."
        $response = $this->post('/payment/order/verify', ['reference' => $reference], $this->secretHeaders(), encrypt: false);
        $body = $response->json() ?? [];

        if (! $this->isSuccess($body)) {
            throw new RuntimeException($body['message'] ?? 'TransactPay order verification failed.');
        }

        $order = $body['data']['order'] ?? $body['data'] ?? [];

        return new TransactPayVerification(
            statusId: (int) ($order['statusId'] ?? 0),
            status: (string) ($order['status'] ?? 'unknown'),
            reference: $order['reference'] ?? $reference,
            amount: isset($order['amount']) ? (float) $order['amount'] : null,
            currency: $order['currency'] ?? null,
        );
    }

    /**
     * Read-only check that the saved secret key actually authenticates.
     * TransactPay has no standalone "check my key" endpoint (every endpoint
     * is order-scoped), so this reuses verifyOrder()'s exact request shape
     * (secretHeaders(), plaintext body, POST /payment/order/verify) with a
     * reference that can never be real — never creates or touches an
     * order. Reads the raw HTTP status directly rather than verifyOrder()'s
     * exception-throwing wrapper: per the docs' own HTTP-status table, 401 =
     * "Missing or invalid API key" (the only definitive auth failure); 404
     * ("resource not found" — the fake reference, as expected) and every
     * other status count as "the key authenticated fine".
     */
    public function testConnection(): bool
    {
        $reference = 'CONNECTION-TEST-'.Str::random(8);

        $response = $this->post('/payment/order/verify', ['reference' => $reference], $this->secretHeaders(), encrypt: false);

        return $response->status() !== 401;
    }

    /**
     * Whether the API envelope reports success. TransactPay signals this with
     * status "success" and statusCode "01" (not a boolean). This is about the
     * request succeeding — NOT whether the payment itself is settled, which is
     * the order's statusId (see TransactPayVerification::isSuccessful).
     *
     * @param  array<string, mixed>  $body
     */
    private function isSuccess(array $body): bool
    {
        return in_array($body['status'] ?? null, ['success', 'Success', true], true)
            || ($body['statusCode'] ?? null) === '01';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @param  bool  $encrypt  Whether this endpoint takes the RSA {"data": ...}
     *                         envelope. True for the public-key create/pay
     *                         requests; false for the secret-key verify request,
     *                         which takes a plaintext body.
     */
    private function post(string $endpoint, array $payload, array $headers, bool $encrypt = true)
    {
        $debug = (bool) config('services.transactpay.debug');
        $willEncrypt = $encrypt && (bool) config('services.transactpay.encrypt_orders');

        if ($debug) {
            // Logged at ERROR level on purpose: staging runs LOG_LEVEL=error, so
            // debug/info lines are dropped — this must show with only the
            // TRANSACTPAY_DEBUG flag on, no LOG_LEVEL change needed. Plaintext
            // payload (so customer.mobile is visible) + a NON-secret key
            // fingerprint. api-key headers and the raw key are never logged.
            Log::error('[TransactPay diag] → request', [
                'endpoint' => $endpoint,
                'will_encrypt' => $willEncrypt,
                'payload' => $payload,
                'encryption_key' => $this->encryptionKeyFingerprint(),
            ]);
        }

        if ($willEncrypt) {
            $payload = ['data' => $this->encrypt($payload)];
            $headers['encryption'] = 'RSA';
        }

        $response = Http::withHeaders($headers)
            ->acceptJson()
            ->post($this->baseUrl.$endpoint, $payload);

        if ($debug) {
            Log::error('[TransactPay diag] ← response', [
                'endpoint' => $endpoint,
                'status' => $response->status(),
                'body' => $response->body(),   // raw gateway response — no secrets
            ]);
        }

        return $response;
    }

    /**
     * A NON-secret fingerprint of the encryption key, for diagnosing a truncated
     * or wrong key on a server WITHOUT ever logging the key itself. A correct
     * TransactPay sandbox key parses to a 4096-bit modulus; a short length or a
     * different sha256_8 than local means the key was mangled or is a different
     * account (the likely cause of a server-only "Mobile field is required").
     *
     * @return array<string, mixed>
     */
    private function encryptionKeyFingerprint(): array
    {
        $raw = $this->resolvedEncryptionKey();

        $info = [
            'length' => strlen($raw),
            'sha256_8' => $raw === '' ? null : substr(hash('sha256', $raw), 0, 8),
        ];

        try {
            $info['modulus_bits'] = $this->loadEncryptionKey()->getLength();
        } catch (\Throwable $e) {
            $info['parse_error'] = $e->getMessage();
        }

        return $info;
    }

    /**
     * RSA (PKCS1 v1.5) encrypt a payload with the TransactPay encryption key,
     * base64-encoded. Only used when services.transactpay.encrypt_orders is on.
     *
     * TransactPay's encryption key is NOT a PEM/DER key: it's a base64-encoded
     * .NET-style XML <RSAKeyValue> blob, usually prefixed with the key size and
     * a bang (e.g. "4096!"). We decode it, strip that prefix, pull the base64
     * Modulus + Exponent, and build the RSA public key from those.
     *
     * @param  array<string, mixed>  $payload
     */
    private function encrypt(array $payload): string
    {
        $ciphertext = $this->loadEncryptionKey()->encrypt((string) json_encode($payload));

        return base64_encode($ciphertext);
    }

    private function loadEncryptionKey(): PublicKey
    {
        $raw = $this->resolvedEncryptionKey();

        if ($raw === '') {
            throw new RuntimeException('TransactPay encryption key (TRANSACTPAY_ENCRYPTION_KEY) is not set.');
        }

        // The dashboard value is base64 of the XML (with a "4096!"-style prefix).
        $xml = base64_decode($raw, true) ?: $raw;
        $xml = preg_replace('/^\d+!/', '', trim($xml));

        if (! preg_match('#<Modulus>(.*?)</Modulus>#s', (string) $xml, $mod)
            || ! preg_match('#<Exponent>(.*?)</Exponent>#s', (string) $xml, $exp)) {
            throw new RuntimeException('TransactPay encryption key is not in the expected RSAKeyValue format.');
        }

        $modulus = new BigInteger(base64_decode(trim($mod[1])), 256);
        $exponent = new BigInteger(base64_decode(trim($exp[1])), 256);

        /** @var PublicKey $key */
        $key = PublicKeyLoader::load(['n' => $modulus, 'e' => $exponent]);

        return $key->withPadding(RSA::ENCRYPTION_PKCS1);
    }

    /** @return array<string, string> */
    private function publicHeaders(): array
    {
        return ['api-key' => (string) (Setting::getSecret('transactpay_public_key') ?: config('services.transactpay.public_key'))];
    }

    /** @return array<string, string> */
    private function secretHeaders(): array
    {
        return ['api-key' => (string) (Setting::getSecret('transactpay_secret_key') ?: config('services.transactpay.secret_key'))];
    }

    /**
     * Admin-set encrypted Setting wins over .env — the same 3-tier
     * resolution (minus the constructor-arg test seam, which this class
     * doesn't have) already used by the SMS providers. `?:` (not `??`) is
     * deliberate: an empty-string decrypted secret must ALSO fall through
     * to config(), not resolve to an empty live key.
     */
    private function resolvedEncryptionKey(): string
    {
        return (string) (Setting::getSecret('transactpay_encryption_key') ?: config('services.transactpay.encryption_key'));
    }

    /** @return array{0: string, 1: string} */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [$name];

        return [$parts[0] ?? $name, $parts[1] ?? $parts[0] ?? $name];
    }
}
