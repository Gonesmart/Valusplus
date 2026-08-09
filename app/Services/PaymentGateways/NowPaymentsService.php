<?php

namespace App\Services\PaymentGateways;

use App\DataTransferObjects\NowPaymentsMinimumAmount;
use App\DataTransferObjects\NowPaymentsPayment;
use App\DataTransferObjects\NowPaymentsPaymentStatus;
use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use stdClass;

/**
 * NOWPayments (crypto/USDT deposits). Today this covers IPN signature
 * verification, a read-only balance/connection check (testConnection()),
 * payment creation (createPayment()), and the server-side re-verify a
 * crediting path needs before trusting any payment as paid
 * (getPaymentStatus()). getPaymentStatus() only reports what the gateway
 * said, no status interpretation, no crediting logic, so no crediting
 * path may ship until a caller wires it in and does that interpretation
 * itself.
 */
class NowPaymentsService
{
    private readonly ?string $ipnSecret;

    private readonly ?string $apiKey;

    private readonly string $baseUrl;

    /**
     * The merchant's NOWPayments Primary/settlement balance currency
     * (currently USDT-TRC20), an ACCOUNT configuration value, not a
     * secret. Used as `currency_to` on minimumPaymentAmount(); see that
     * method's docblock for why it must match the NOWPayments dashboard.
     */
    private readonly string $settlementCurrency;

    /**
     * Why the last testConnection() call returned false, for a caller (e.g.
     * the admin Settings screen) that wants to say WHICH failure happened
     * instead of one generic message. Null on success or before any call.
     */
    private ?string $lastFailureReason = null;

    /**
     * $ipnSecret stays the FIRST param (unchanged) so existing callers that
     * pass it positionally are unaffected by $apiKey's addition.
     */
    public function __construct(
        ?string $ipnSecret = null,
        ?string $apiKey = null,
        ?string $baseUrl = null,
        ?string $settlementCurrency = null,
    ) {
        // Key resolution: an explicit constructor arg wins (test seam), then
        // the admin-set encrypted secret in Settings, then the .env/config
        // fallback, the same 3-tier pattern SmsPoolProvider/GetATextProvider
        // already use for their API keys.
        $this->ipnSecret = $ipnSecret ?? (Setting::getSecret('nowpayments_ipn_secret') ?: config('services.nowpayments.ipn_secret'));
        $this->apiKey = $apiKey ?? (Setting::getSecret('nowpayments_api_key') ?: config('services.nowpayments.api_key'));
        $this->baseUrl = rtrim($baseUrl ?? (string) config('services.nowpayments.base_url'), '/');
        // Plain config, not a secret, no Setting::getSecret() tier here.
        $this->settlementCurrency = $settlementCurrency ?? (string) config('services.nowpayments.settlement_currency');
    }

    /**
     * A NOWPayments API request carrying the auth header, pinned to IPv4.
     * NOWPayments' API IP-whitelist only accepts IPv4 addresses, but this
     * shared host otherwise egresses over IPv6, which the whitelist rejects
     * (403 ENDPOINT_NOT_ALLOWED). Forcing IPv4 makes every call leave from the
     * server's stable IPv4, the address registered in the NOWPayments
     * dashboard, so a whitelisted key authenticates deterministically.
     */
    private function apiRequest(): PendingRequest
    {
        return Http::withHeaders(['x-api-key' => $this->apiKey])
            ->withOptions(['force_ip_resolve' => 'v4']);
    }

    /**
     * Verifies an IPN webhook's `x-nowpayments-sig` header against the raw
     * request body. This proves the message came from NOWPayments, it does
     * NOT prove funds arrived; callers must still re-verify via
     * GET /v1/payment/{id} before crediting anything (getPaymentStatus()).
     *
     * Algorithm mirrors NOWPayments' own PHP example (recursive tksort() +
     * JSON_UNESCAPED_SLASHES + HMAC-SHA512), with one deliberate deviation:
     * hash_equals() for a constant-time comparison instead of the example's
     * naive `==`, consistent with how every other trust boundary in this
     * codebase treats signature comparison as security-critical.
     *
     * Fails closed (returns false, never throws) on a missing/empty header,
     * empty body, unset secret, or malformed/non-object JSON.
     */
    public function verifyIpnSignature(string $rawBody, ?string $sigHeader): bool
    {
        if ($sigHeader === null || $sigHeader === '') {
            return false;
        }

        if ($rawBody === '') {
            return false;
        }

        if ($this->ipnSecret === null || $this->ipnSecret === '') {
            return false;
        }

        $decoded = json_decode($rawBody, true);

        if (! is_array($decoded)) {
            return false;
        }

        $this->recursiveKeySort($decoded);

        $canonical = json_encode($decoded, JSON_UNESCAPED_SLASHES);

        if ($canonical === false) {
            return false;
        }

        $expected = hash_hmac('sha512', $canonical, $this->ipnSecret);

        return hash_equals($expected, $sigHeader);
    }

    /**
     * Read-only check that the saved API key actually authenticates, * GET /v1/balance (confirmed in the official docs: requires x-api-key,
     * returns {"<currency>": {"amount","pendingAmount"}, ...}). Deliberately
     * NOT GET /v1/status, that endpoint needs no auth at all, so it can't
     * prove anything about the key. Never moves money, never creates a
     * payment. A genuine connection failure (Illuminate's ConnectionException)
     * bubbles up uncaught so the caller can distinguish "key rejected" from
     * "couldn't reach NOWPayments".
     *
     * Requires POSITIVE evidence of success: HTTP 200, a JSON body, AND that
     * body shaped like the documented balance response (an object keyed by
     * currency, each value carrying "amount"), not merely "wasn't a
     * 401/403". A 500, an HTML error/proxy page, or a 200 JSON error
     * envelope are all rejected as false, same as an outright 401/403, see
     * lastFailureReason() to tell those apart without changing this method's
     * bool contract. Short-circuits to false WITHOUT making an HTTP call if
     * no API key resolved at all (Settings and .env both empty), otherwise
     * an unset key would hit the gateway with a blank header, come back
     * 401, and misreport as 'key_rejected' rather than "nothing configured".
     */
    public function testConnection(): bool
    {
        $this->lastFailureReason = null;

        if ($this->apiKey === null || trim($this->apiKey) === '') {
            $this->lastFailureReason = 'not_configured';

            return false;
        }

        $response = $this->apiRequest()
            ->get($this->baseUrl.'/v1/balance');

        if (in_array($response->status(), [401, 403], true)) {
            $this->lastFailureReason = 'key_rejected';

            return false;
        }

        if ($this->looksLikeBalanceResponse($response)) {
            return true;
        }

        $this->lastFailureReason = 'invalid_response';

        return false;
    }

    /**
     * Creates a NOWPayments payment (POST /v1/payment) for a wallet-funding
     * crypto deposit. `is_fixed_rate` and `is_fee_paid_by_user` are
     * hardcoded true on EVERY call, a locked money-behaviour decision, not
     * a caller-configurable option (is_fee_paid_by_user requires
     * is_fixed_rate, see reference/Api-docs/nowpayments-endpoints.md).
     * `price_amount` is sent exactly as given: NOWPayments already deducts
     * its own 0.5% on their side, so no markup is applied here.
     *
     * `->timeout(30)`, no `->retry()`, a retried create-payment call risks
     * creating a second, independent upstream payment for the same deposit
     * (there is no idempotency key we control on this endpoint the way
     * gateway_reference works for TransactPay).
     *
     * Throws on anything short of a full, well-formed success: a non-2xx
     * status, a non-JSON body, a 2xx body missing `payment_id`,
     * `pay_address`, `pay_amount`, or `price_amount`, or a 2xx body where
     * `payment_id` is the string `"0"` or `pay_amount`/`price_amount` is
     * present but not a positive number, a partial or semantically-invalid
     * response is never treated as success. Every failure is logged with
     * the order_id and HTTP status; the API key is never logged.
     */
    public function createPayment(
        float $priceAmountUsd,
        string $payCurrency,
        string $orderId,
        string $ipnCallbackUrl,
    ): NowPaymentsPayment {
        $response = $this->apiRequest()
            ->timeout(30)
            ->post($this->baseUrl.'/v1/payment', [
                'price_amount' => $priceAmountUsd,
                'price_currency' => 'usd',
                'pay_currency' => $payCurrency,
                'order_id' => $orderId,
                'ipn_callback_url' => $ipnCallbackUrl,
                'is_fixed_rate' => true,
                'is_fee_paid_by_user' => true,
            ]);

        if (! $response->successful()) {
            Log::warning('NOWPayments create-payment failed', [
                'order_id' => $orderId,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments create-payment failed with HTTP '.$response->status());
        }

        $decoded = json_decode($response->body(), true);

        if (! is_array($decoded)) {
            Log::warning('NOWPayments create-payment returned a non-JSON body', [
                'order_id' => $orderId,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments create-payment returned a non-JSON response.');
        }

        if (! isset($decoded['payment_id']) || empty($decoded['pay_address'])
            || ! isset($decoded['pay_amount']) || ! isset($decoded['price_amount'])) {
            Log::warning('NOWPayments create-payment response missing required fields', [
                'order_id' => $orderId,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments create-payment response is missing required fields.');
        }

        // Distinct from the presence check above: payment_id being the
        // string "0", or pay_amount/price_amount being SET but zero, are
        // different failures from being absent entirely, NOWPayments
        // returning a sentinel "0" ID or a zero amount is still a broken
        // response, just not one isset() catches (payment_id is a numeric
        // string, so empty() would have misreported "0" as missing rather
        // than present-but-invalid). A customer must never be told to send
        // "0.00000000 BTC", and a zero price_amount would credit nothing.
        if ((string) $decoded['payment_id'] === '0'
            || (float) $decoded['pay_amount'] <= 0 || (float) $decoded['price_amount'] <= 0) {
            Log::warning('NOWPayments create-payment response has an invalid field value', [
                'order_id' => $orderId,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments create-payment response has an invalid field value.');
        }

        return new NowPaymentsPayment(
            paymentId: (string) $decoded['payment_id'],
            payAddress: (string) $decoded['pay_address'],
            payCurrency: (string) ($decoded['pay_currency'] ?? $payCurrency),
            payAmount: (float) $decoded['pay_amount'],
            priceAmount: (float) $decoded['price_amount'],
            expirationEstimateDate: $decoded['expiration_estimate_date'] ?? null,
            purchaseId: isset($decoded['purchase_id']) ? (string) $decoded['purchase_id'] : null,
        );
    }

    /**
     * The server-side re-verify a crediting path needs before trusting any
     * NOWPayments payment as paid (GET /v1/payment/{payment_id}), the
     * trust anchor verifyIpnSignature()'s docblock refers to. An IPN
     * signature only proves the message came from NOWPayments; it does NOT
     * prove funds arrived, so a caller must call this before crediting
     * anything.
     *
     * This method ONLY reports what the gateway said. No status
     * interpretation lives here, no "is this finished", no branching on
     * partially_paid, no comparison against a deposit row. That belongs to
     * the caller, once one exists.
     *
     * `->timeout(30)`, no `->retry()`, same call shape as createPayment().
     *
     * Throws on a non-2xx status, a non-JSON body, a 2xx body missing
     * `payment_status`, `price_amount`, or `payment_id`, `price_amount`
     * present but not a positive number, or a `payment_id` that doesn't
     * match the one requested, a malformed or mismatched status response
     * must never be mistakable for a valid one. Every failure is logged
     * with the payment_id and HTTP status; the API key is never logged.
     */
    public function getPaymentStatus(string $paymentId): NowPaymentsPaymentStatus
    {
        $response = $this->apiRequest()
            ->timeout(30)
            ->get($this->baseUrl.'/v1/payment/'.$paymentId);

        if (! $response->successful()) {
            Log::warning('NOWPayments payment-status failed', [
                'payment_id' => $paymentId,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments payment-status failed with HTTP '.$response->status());
        }

        $decoded = json_decode($response->body(), true);

        if (! is_array($decoded)) {
            Log::warning('NOWPayments payment-status returned a non-JSON body', [
                'payment_id' => $paymentId,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments payment-status returned a non-JSON response.');
        }

        if (! isset($decoded['payment_status']) || ! isset($decoded['price_amount']) || ! isset($decoded['payment_id'])) {
            Log::warning('NOWPayments payment-status response missing required fields', [
                'payment_id' => $paymentId,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments payment-status response is missing required fields.');
        }

        if ((float) $decoded['price_amount'] <= 0) {
            Log::warning('NOWPayments payment-status response has an invalid field value', [
                'payment_id' => $paymentId,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments payment-status response has an invalid field value.');
        }

        if ((string) $decoded['payment_id'] !== $paymentId) {
            Log::warning('NOWPayments payment-status response payment_id does not match the requested payment_id', [
                'payment_id' => $paymentId,
                'response_payment_id' => (string) $decoded['payment_id'],
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments payment-status response payment_id does not match the requested payment_id.');
        }

        return new NowPaymentsPaymentStatus(
            paymentId: (string) $decoded['payment_id'],
            paymentStatus: (string) $decoded['payment_status'],
            priceAmount: (float) $decoded['price_amount'],
            priceCurrency: isset($decoded['price_currency']) ? (string) $decoded['price_currency'] : null,
            payAmount: isset($decoded['pay_amount']) ? (float) $decoded['pay_amount'] : null,
            actuallyPaid: isset($decoded['actually_paid']) ? (float) $decoded['actually_paid'] : null,
            payCurrency: isset($decoded['pay_currency']) ? (string) $decoded['pay_currency'] : null,
            orderId: isset($decoded['order_id']) ? (string) $decoded['order_id'] : null,
            parentPaymentId: isset($decoded['parent_payment_id']) ? (string) $decoded['parent_payment_id'] : null,
        );
    }

    /**
     * The minimum payment amount for a currency pair (GET /v1/min-amount), * must be checked BEFORE createPayment(), since a below-minimum payment
     * cannot settle (reference/Api-docs/nowpayments-endpoints.md #3).
     *
     * `is_fixed_rate`/`is_fee_paid_by_user` are sent hardcoded true, same
     * locked decision as createPayment(), the minimum quoted for a
     * floating-rate payment can differ from a fixed-rate one, and a minimum
     * that doesn't match the payment we actually create is worse than
     * useless. Sent as the STRING `'True'`, not a native bool: this is a
     * query string, not createPayment()'s JSON body, and the docs' own
     * example shows `is_fixed_rate=False`, a capitalized string literal, * not `1`/empty, which is what PHP's query-string serializer would
     * produce from a native `true`/`false`.
     *
     * `currency_to` is the merchant's NOWPayments Primary/settlement
     * balance currency (USDT-TRC20), read from
     * config('services.nowpayments.settlement_currency') via the
     * constructor (see $settlementCurrency), an ACCOUNT configuration
     * value, not a hardcoded assumption. If the Primary balance is ever
     * changed in the NOWPayments dashboard, this config value must change
     * to match, or the minimum returned will be for a conversion path our
     * payments don't actually take.
     *
     * `fiat_equivalent` stays hardcoded 'usd': USD is our internal
     * accounting currency, and the floor we ultimately compare against is
     * a USD figure, this is independent of whatever currency_to is.
     *
     * `->timeout(15)`, this sits in front of a page render, so it must
     * fail fast. `->retry(2, 200, throw: false)`, unlike createPayment(),
     * this call is read-only and creates nothing upstream, so retrying a
     * transient failure is safe; `throw: false` keeps retry() from raising
     * its own RequestException so the guards below (which log the status
     * and throw our own RuntimeException) still run on an exhausted retry.
     *
     * Throws on a non-2xx status, a non-JSON body, a 2xx body missing
     * `min_amount` or `fiat_equivalent`, or either being present but not a
     * positive number, returning a default/zero/null here would let a
     * sub-minimum payment through to createPayment(), which NOWPayments
     * would reject or accept into a partially_paid state needing manual
     * review. Every failure is logged with the currency pair and HTTP
     * status; the API key is never logged.
     */
    public function minimumPaymentAmount(string $payCurrency): NowPaymentsMinimumAmount
    {
        $currencyTo = $this->settlementCurrency;

        $response = $this->apiRequest()
            ->timeout(15)
            // throw: false, a non-2xx after retries exhausted must return
            // control to the guard below (for logging + our own exception
            // type), not have retry() throw its own RequestException first.
            ->retry(2, 200, throw: false)
            ->get($this->baseUrl.'/v1/min-amount', [
                'currency_from' => $payCurrency,
                'currency_to' => $currencyTo,
                'fiat_equivalent' => 'usd',
                'is_fixed_rate' => 'True',
                'is_fee_paid_by_user' => 'True',
            ]);

        if (! $response->successful()) {
            Log::warning('NOWPayments min-amount failed', [
                'currency_from' => $payCurrency,
                'currency_to' => $currencyTo,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments min-amount failed with HTTP '.$response->status());
        }

        $decoded = json_decode($response->body(), true);

        if (! is_array($decoded)) {
            Log::warning('NOWPayments min-amount returned a non-JSON body', [
                'currency_from' => $payCurrency,
                'currency_to' => $currencyTo,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments min-amount returned a non-JSON response.');
        }

        if (! isset($decoded['min_amount']) || ! isset($decoded['fiat_equivalent'])) {
            Log::warning('NOWPayments min-amount response missing required fields', [
                'currency_from' => $payCurrency,
                'currency_to' => $currencyTo,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments min-amount response is missing required fields.');
        }

        if ((float) $decoded['min_amount'] <= 0 || (float) $decoded['fiat_equivalent'] <= 0) {
            Log::warning('NOWPayments min-amount response has an invalid field value', [
                'currency_from' => $payCurrency,
                'currency_to' => $currencyTo,
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments min-amount response has an invalid field value.');
        }

        return new NowPaymentsMinimumAmount(
            currencyFrom: (string) ($decoded['currency_from'] ?? $payCurrency),
            currencyTo: (string) ($decoded['currency_to'] ?? $currencyTo),
            minAmount: (float) $decoded['min_amount'],
            fiatEquivalent: (float) $decoded['fiat_equivalent'],
        );
    }

    /**
     * The currencies NOWPayments will ACCEPT for a payment (GET
     * /v1/currencies).
     *
     * This endpoint has proven unreliable in practice: on 30 July 2026,
     * identical requests minutes apart returned 232 currencies, then 0
     * (`{"currencies":[]}` at HTTP 200), then 232 again. The cause is
     * unknown, possibly rate limiting that returns an empty payload
     * instead of a 429. Because of this, an empty result here means
     * "unknown", NOT "no coins available", and this method must NEVER sit
     * in a customer request path, it is an admin diagnostic only.
     *
     * Do NOT re-add `fixed_rate` to this request. Not because it was ever
     * shown to cause the empty list, it wasn't; the bare call with no
     * params also came back empty, but because it is undocumented in
     * practice and would add another variable to an already-unreliable
     * endpoint. The reference doc (nowpayments-endpoints.md #2) documents
     * `fixed_rate=true` as the intended query; do not trust that.
     *
     * This is NOT the list of coins we OFFER. What NOWPayments will accept
     * and what we choose to expose to a customer are separate decisions, * the offered list is config-driven elsewhere. Do not wire this
     * directly into a customer-facing dropdown in a future edit.
     *
     * SHAPE MISMATCH vs the reference doc: nowpayments-endpoints.md #2
     * states `currencies` is a flat array of ticker strings. One LIVE call
     * instead returned an array of OBJECTS, `{"currency": "...",
     * "min_amount": ..., "max_amount": ...}` per entry. This method accepts
     * EITHER a plain string entry or an object entry (extracting
     * `currency` from it), so it tolerates both without guessing which one
     * a given call will get.
     *
     * The per-entry `min_amount`/`max_amount` are DELIBERATELY DISCARDED,
     * not returned: they are in the coin's own units against an unstated
     * currency_to pair, not a USD-comparable figure. Do NOT wire them in
     * as a deposit minimum anywhere, minimumPaymentAmount() is the
     * endpoint that gives a real, comparable USD floor for a specific pair.
     *
     * `->timeout(15)`, `->retry(2, 200, throw: false)`, same reasoning as
     * minimumPaymentAmount(): read-only, creates nothing upstream, so
     * retrying a transient failure is safe, and `throw: false` keeps
     * retry() from raising its own RequestException so the guards below
     * (logging + our own exception type) still run on an exhausted retry.
     *
     * Throws on a non-2xx status, a non-JSON body, a body missing
     * `currencies`, `currencies` present but not a non-empty array, or any
     * entry that is neither a string nor an object carrying a string
     * `currency` key. Never returns an empty array on failure, a silently
     * empty list would render a deposit page with no coins and look like a
     * deliberate product decision rather than an outage. Every failure is
     * logged with the HTTP status; the API key is never logged.
     *
     * The return value is deduped, either response shape could repeat a
     * ticker, which would otherwise surface twice in any list built from this.
     *
     * @return array<int, string>
     */
    public function availableCurrencies(): array
    {
        $response = $this->apiRequest()
            ->timeout(15)
            ->retry(2, 200, throw: false)
            ->get($this->baseUrl.'/v1/currencies');

        if (! $response->successful()) {
            Log::warning('NOWPayments currencies failed', [
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments currencies failed with HTTP '.$response->status());
        }

        $decoded = json_decode($response->body(), true);

        if (! is_array($decoded)) {
            Log::warning('NOWPayments currencies returned a non-JSON body', [
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments currencies returned a non-JSON response.');
        }

        if (! isset($decoded['currencies']) || ! is_array($decoded['currencies']) || $decoded['currencies'] === []) {
            Log::warning('NOWPayments currencies response missing or empty currencies list', [
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments currencies response is missing a non-empty currencies list.');
        }

        $tickers = [];

        foreach ($decoded['currencies'] as $entry) {
            if (is_string($entry)) {
                $tickers[] = $entry;

                continue;
            }

            if (is_array($entry) && isset($entry['currency']) && is_string($entry['currency'])) {
                $tickers[] = $entry['currency'];

                continue;
            }

            Log::warning('NOWPayments currencies response has an entry that is neither a string nor a currency object', [
                'status' => $response->status(),
            ]);

            throw new RuntimeException('NOWPayments currencies response has an unrecognized entry shape.');
        }

        return array_values(array_unique($tickers));
    }

    /**
     * Why the last testConnection() call failed: 'not_configured' (no API
     * key resolved at all, from either Settings or .env, no HTTP call was
     * even made), 'key_rejected' (401/403), 'invalid_response' (anything
     * else, wrong status, non-JSON body, or JSON that isn't
     * balance-shaped), or null (last call succeeded, or testConnection()
     * hasn't been called yet).
     */
    public function lastFailureReason(): ?string
    {
        return $this->lastFailureReason;
    }

    /**
     * True for a 200 response whose body is valid JSON decoding to either an
     * empty object ({}, a fresh account with no currency balances yet is
     * still a valid, authenticated response) or a non-empty object where
     * every value is itself an object carrying an "amount" property, the
     * documented GET /v1/balance shape.
     *
     * Decodes WITHOUT the assoc flag deliberately: json_decode(..., true)
     * collapses both '{}' and '[]' to the same PHP `[]`, which would make a
     * legitimate empty-object response indistinguishable from a JSON list
     * (which must be rejected). Decoding to stdClass/array instead keeps
     * that distinction, '{}' becomes an empty stdClass, '[]' an empty
     * array, so an empty balance object isn't mistaken for a rejected
     * shape, and a genuine list still is.
     */
    private function looksLikeBalanceResponse(Response $response): bool
    {
        if ($response->status() !== 200) {
            return false;
        }

        $decoded = json_decode($response->body());

        if (json_last_error() !== JSON_ERROR_NONE || ! ($decoded instanceof stdClass)) {
            return false;
        }

        $balances = get_object_vars($decoded);

        if ($balances === []) {
            return true;
        }

        foreach ($balances as $value) {
            if (! ($value instanceof stdClass) || ! property_exists($value, 'amount')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<array-key, mixed>  $array
     */
    private function recursiveKeySort(array &$array): void
    {
        ksort($array);

        foreach ($array as &$value) {
            if (is_array($value)) {
                $this->recursiveKeySort($value);
            }
        }
    }
}
