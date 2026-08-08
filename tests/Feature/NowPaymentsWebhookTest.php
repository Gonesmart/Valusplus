<?php

namespace Tests\Feature;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use App\Enums\WebhookSource;
use App\Models\Deposit;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WebhookLog;
use App\Services\PaymentGateways\NowPaymentsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * NowPaymentsWebhookController now verifies the IPN signature and, on a
 * verified payload, re-verifies server-side via DepositService::creditCrypto()
 * before crediting. These tests pin: a valid signature credits exactly once,
 * a forged signature never even reaches the gateway, an unknown payment_id
 * is refused without a gateway call, and a duplicate delivery of the same
 * valid payload is a no-op the second time.
 */
class NowPaymentsWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-ipn-secret-do-not-use';

    /**
     * Same shape/values as NowPaymentsServiceTest::RAW_BODY, but supplied as
     * a PHP array (payment_id 123456789, price_amount 1) — postJson()
     * re-serializes it, which is fine: verifyIpnSignature() decodes,
     * recursively ksorts, and re-encodes before hashing, so the exact wire
     * byte order never matters, only the decoded content does.
     */
    private const PAYLOAD = [
        'payment_id' => 123456789,
        'parent_payment_id' => null,
        'payment_status' => 'finished',
        'pay_address' => 'address',
        'payin_extra_id' => null,
        'price_amount' => 1,
        'price_currency' => 'usd',
        'pay_amount' => 15,
        'actually_paid' => 15,
        'pay_currency' => 'trx',
        'order_id' => null,
        'order_description' => null,
        'purchase_id' => '123456789',
        'outcome_amount' => 14.8106,
        'outcome_currency' => 'trx',
        'ipn_callback_url' => 'https://deraauth.com/webhooks/nowpayments',
        'fee' => [
            'currency' => 'btc',
            'depositFee' => 0.09853637216235617,
            'withdrawalFee' => 0,
            'serviceFee' => 0,
        ],
    ];

    /** hmac-sha512(canonical(PAYLOAD), SECRET) — precomputed in NowPaymentsServiceTest, reused here. */
    private const VALID_SIGNATURE = 'e7dc164f68d8a284c593866a5a288c353b5cf1654db59d27c7747873ae958bdc7557e462a6bbeeff21b0c31256e3787e2854c632d57e6c5ed7f41bea541443ef';

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(NowPaymentsService::class, new NowPaymentsService(self::SECRET));
    }

    private function makeDeposit(User $user, string $providerPaymentId = '123456789', float $amountUsd = 1.0): Deposit
    {
        return $user->deposits()->create([
            'gateway' => 'nowpayments',
            'gateway_reference' => 'REF-'.$providerPaymentId,
            'provider_payment_id' => $providerPaymentId,
            'amount_ngn' => null, 'fee_ngn' => 0, 'net_amount_ngn' => null, 'rate_applied' => null,
            'amount_usd' => $amountUsd, 'method' => DepositMethod::Crypto, 'status' => DepositStatus::Pending,
        ]);
    }

    /**
     * NOWPayments must never see a 500 from this endpoint — a malformed or
     * empty body must not throw past verifyIpnSignature() (which fails
     * closed on invalid JSON) into an unhandled exception, or a delivery
     * failure would trigger a NOWPayments retry storm.
     */
    public function test_malformed_or_empty_body_still_returns_ok_and_still_logs(): void
    {
        $this->call('POST', route('webhooks.nowpayments'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], '{not valid json')->assertOk()->assertJson(['status' => 'ok']);

        $log = WebhookLog::sole();
        $this->assertSame(WebhookSource::NowPayments, $log->source);
        $this->assertFalse($log->verified);
        $this->assertFalse($log->processed);
    }

    /**
     * If the code failed to verify the signature, decode the payload, or
     * call creditCrypto(), this would either not credit the wallet at all
     * or credit the wrong amount.
     */
    public function test_valid_signature_credits_the_wallet_exactly_once(): void
    {
        $user = User::factory()->create(['balance' => 10]);
        $deposit = $this->makeDeposit($user);

        Http::fake([
            'api.nowpayments.io/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'finished',
                'price_amount' => 1,
            ], 200),
        ]);

        $this->postJson(route('webhooks.nowpayments'), self::PAYLOAD, [
            'x-nowpayments-sig' => self::VALID_SIGNATURE,
        ])->assertOk()->assertJson(['status' => 'ok']);

        $this->assertSame('11.0000', (string) $user->fresh()->balance);
        $this->assertSame(DepositStatus::Completed, $deposit->fresh()->status);
        $this->assertSame(1, Transaction::count());

        $log = WebhookLog::sole();
        $this->assertTrue($log->verified);
        $this->assertTrue($log->processed);
    }

    /**
     * If the code credited on a forged signature, or called the gateway
     * before/regardless of verifying, Http::assertNothingSent() would fail
     * here — checking the balance alone would NOT catch "called the gateway
     * then declined to credit", since that also leaves the balance unchanged.
     */
    public function test_forged_signature_does_not_credit_and_never_contacts_the_gateway(): void
    {
        $user = User::factory()->create(['balance' => 10]);
        $this->makeDeposit($user);

        Http::fake();

        $this->postJson(route('webhooks.nowpayments'), self::PAYLOAD, [
            'x-nowpayments-sig' => 'not-the-real-signature',
        ])->assertOk()->assertJson(['status' => 'ok']);

        Http::assertNothingSent();

        $this->assertSame('10.0000', (string) $user->fresh()->balance);
        $this->assertSame(0, Transaction::count());

        $log = WebhookLog::sole();
        $this->assertFalse($log->verified);
        $this->assertFalse($log->processed);
    }

    /**
     * If the code called the gateway before checking whether a matching
     * deposit exists, Http::assertNothingSent() would fail. If it failed to
     * log a warning for the miss, the Log assertion below would fail.
     */
    public function test_unknown_payment_id_logs_a_warning_and_makes_no_http_call(): void
    {
        Log::spy();
        Http::fake();

        $this->postJson(route('webhooks.nowpayments'), self::PAYLOAD, [
            'x-nowpayments-sig' => self::VALID_SIGNATURE,
        ])->assertOk()->assertJson(['status' => 'ok']);

        Http::assertNothingSent();

        Log::shouldHaveReceived('warning')
            ->with('NOWPayments credit for unknown provider_payment_id', ['provider_payment_id' => '123456789']);

        $this->assertSame(0, Deposit::count());
        $this->assertSame(0, Transaction::count());

        $log = WebhookLog::sole();
        $this->assertTrue($log->verified);
        $this->assertFalse($log->processed);
    }

    /**
     * If the code re-credited on the second delivery instead of taking the
     * fast idempotent path, the balance would be credited twice and a second
     * gateway call would fire — either would be caught below.
     */
    public function test_duplicate_delivery_of_the_same_valid_payload_credits_once(): void
    {
        $user = User::factory()->create(['balance' => 10]);
        $this->makeDeposit($user);

        Http::fake([
            'api.nowpayments.io/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'finished',
                'price_amount' => 1,
            ], 200),
        ]);

        $this->postJson(route('webhooks.nowpayments'), self::PAYLOAD, [
            'x-nowpayments-sig' => self::VALID_SIGNATURE,
        ])->assertOk();

        $this->postJson(route('webhooks.nowpayments'), self::PAYLOAD, [
            'x-nowpayments-sig' => self::VALID_SIGNATURE,
        ])->assertOk();

        $this->assertSame('11.0000', (string) $user->fresh()->balance);
        $this->assertSame(1, Transaction::count());
        Http::assertSentCount(1);

        $this->assertSame(2, WebhookLog::count());
        $this->assertTrue(WebhookLog::latest('id')->first()->processed);
    }
}
