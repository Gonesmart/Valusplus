<?php

namespace Tests\Feature;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use App\Enums\TransactionType;
use App\Models\Deposit;
use App\Models\User;
use App\Models\WebhookLog;
use App\Services\DepositService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DepositFlowTest extends TestCase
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
        // usd_ngn effective rate = 1650 * 1.02 = 1683
        \App\Models\Setting::set('usd_ngn_rate', '1650');
        \App\Models\Setting::set('usd_ngn_buffer_percent', '2');
    }

    /**
     * Covers the retained bank-transfer fallback (DepositService::initiate()
     * + payWithBankTransfer()), NOT the live deposit path, WalletController
     * ::deposit() now calls initiateHostedCheckout() instead. A pass here is
     * not evidence the main flow works.
     */
    public function test_initiate_creates_pending_deposit_and_shows_transfer_details(): void
    {
        Http::fake([
            self::BASE.'/payment/order/create' => Http::response([
                'status' => 'success', 'statusCode' => '01',
                'data' => ['order' => ['reference' => 'X', 'statusId' => 1]],
            ]),
            self::BASE.'/payment/order/pay' => Http::response([
                'status' => 'success', 'statusCode' => '01',
                'data' => [
                    'bankTransferDetails' => [
                        'bankAccount' => 'TRP3563212',
                        'accountName' => 'Transact Pay',
                        'bankName' => 'Wema Bank',
                    ],
                    'orderPayment' => ['statusId' => 2, 'fee' => 75, 'totalAmount' => 5075],
                ],
            ]),
        ]);

        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0, 'phone' => '08012345678']);

        $deposit = app(DepositService::class)->initiate($user, 5000);

        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame('5000.00', (string) $deposit->amount_ngn);
        $this->assertSame('75.00', (string) $deposit->fee_ngn);
        $this->assertSame('1683.0000', (string) $deposit->rate_applied);
        // 5000 / 1683 = 2.9709
        $this->assertSame('2.9709', (string) $deposit->amount_usd);
        // Bank details captured for display.
        $this->assertSame('TRP3563212', $deposit->meta['account_number']);
        $this->assertSame('Wema Bank', $deposit->meta['bank_name']);
        $this->assertEquals(5075, $deposit->meta['total_ngn']);
        // Still pending, nothing credited until the transfer is verified.
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
    }

    /**
     * Covers the retained bank-transfer fallback (DepositService::initiate()
     * + payWithBankTransfer()), NOT the live deposit path, WalletController
     * ::deposit() now calls initiateHostedCheckout() instead. A pass here is
     * not evidence the main flow works.
     */
    public function test_initiate_sends_documented_create_and_pay_payloads(): void
    {
        // Plaintext (unencrypted) body so we can read exactly what gets sent.
        config(['services.transactpay.encrypt_orders' => false]);

        Http::fake([
            self::BASE.'/payment/order/create' => Http::response([
                'status' => 'success', 'statusCode' => '01',
                'data' => ['order' => ['reference' => 'X', 'statusId' => 1]],
            ]),
            self::BASE.'/payment/order/pay' => Http::response([
                'status' => 'success', 'statusCode' => '01',
                'data' => [
                    'bankTransferDetails' => ['bankAccount' => 'TRP1', 'accountName' => 'x', 'bankName' => 'Wema Bank'],
                    'orderPayment' => ['fee' => 75, 'totalAmount' => 5075],
                ],
            ]),
        ]);

        // Mirrors the server case: a user with no prior phone submits one at Fund Wallet.
        $user = User::factory()->create(['phone' => '08034561278']);

        app(DepositService::class)->initiate($user, 5000);

        // CREATE carries the customer mobile (this is the ONLY step that takes it).
        Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
            return str_contains($request->url(), '/payment/order/create')
                && data_get($request->data(), 'customer.mobile') === '08034561278';
        });

        // PAY matches the documented bank-transfer payload EXACTLY: reference,
        // paymentoption, country, BankTransfer, and, per the TransactPay spec,
        // NO mobile/customer block (the order carries the mobile from create).
        Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
            if (! str_contains($request->url(), '/payment/order/pay')) {
                return false;
            }
            $d = $request->data();

            return ($d['paymentoption'] ?? null) === 'bank-transfer'
                && ($d['country'] ?? null) === 'NG'
                && array_key_exists('reference', $d)
                && array_key_exists('BankTransfer', $d)
                && ! array_key_exists('customer', $d)
                && ! array_key_exists('mobile', $d);
        });
    }

    public function test_create_order_fails_fast_with_a_clear_error_when_user_has_no_phone(): void
    {
        // No Http::fake, the guard must throw BEFORE any gateway call, so the
        // failure is our clear message, not TransactPay's "Mobile field is required".
        $user = User::factory()->create(['phone' => null]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/phone|mobile/i');

        (new \App\Services\PaymentGateways\TransactPayService)
            ->createOrder($user, 5000, 'REF-TEST', 'https://demo.example/callback');
    }

    public function test_deposit_requires_a_phone_number_and_makes_no_gateway_call_without_one(): void
    {
        // No Http::fake, preventStrayRequests would fail if TransactPay were hit.
        $user = User::factory()->create(['balance' => 0, 'phone' => null]);

        $this->actingAs($user)->post(route('wallet.deposit'), ['amount_ngn' => 5000])
            ->assertSessionHasErrors('phone');

        $this->assertSame(0, Deposit::count());
    }

    public function test_hosted_checkout_deposit_creates_pending_deposit_and_redirects_to_gateway_url(): void
    {
        // Wrong: if initiateHostedCheckout() doesn't call createPaymentLink()
        // or mishandles its response, the customer is redirected nowhere (or
        // somewhere wrong) instead of TransactPay's real checkout page.
        Http::fake([
            self::BASE.'/payment/create' => Http::response([
                'isSuccess' => true,
                'redirectUrl' => 'https://payment-link.transactpay.ai/payment/checkout/HOSTED1',
                'orderId' => 1,
            ]),
        ]);

        $user = User::factory()->create(['phone' => '08012345678', 'balance' => 0]);

        $response = $this->actingAs($user)->post(route('wallet.deposit'), ['amount_ngn' => 5000]);

        $deposit = Deposit::sole();
        $response->assertRedirect('https://payment-link.transactpay.ai/payment/checkout/HOSTED1');
        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame('5000.00', (string) $deposit->amount_ngn);
        $this->assertSame('1683.0000', (string) $deposit->rate_applied);
        $this->assertSame('2.9709', (string) $deposit->amount_usd);

        // The RedirectUrl we hand TransactPay must carry the reference
        // ourselves, TransactPay is not documented to append one on return.
        Http::assertSent(function ($request) use ($deposit) {
            return str_contains($request->url(), '/payment/create')
                && str_contains((string) data_get($request->data(), 'payment.RedirectUrl'), $deposit->gateway_reference);
        });
    }

    public function test_hosted_checkout_deposit_leaves_no_deposit_row_when_gateway_call_fails(): void
    {
        // Wrong: if the deposit row is written before the gateway call (as
        // initiate() does) instead of after (as initiateCrypto() does), a
        // failed /payment/create call would still leave behind an orphaned
        // Pending row that never goes anywhere.
        Http::fake([
            self::BASE.'/payment/create' => Http::response([
                'isSuccess' => false,
                'message' => 'Invalid amount',
            ], 400),
        ]);

        $user = User::factory()->create(['phone' => '08012345678', 'balance' => 0]);

        $this->actingAs($user)->post(route('wallet.deposit'), ['amount_ngn' => 5000])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, Deposit::count());
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
    }

    public function test_checkout_return_route_credits_once_and_ignores_repeat_visits(): void
    {
        // Wrong: if the return route credited directly instead of going
        // through confirm()'s idempotent lock+re-check, or a page refresh
        // re-triggered a credit, hitting this URL twice would double the
        // customer's balance.
        [$user, $deposit] = $this->pendingDeposit();

        Http::fake([
            self::BASE.'/payment/order/verify' => $this->verifyResponse(5, 'Successful', 5000),
        ]);

        $this->actingAs($user)
            ->get(route('wallet.callback', ['reference' => $deposit->gateway_reference]))
            ->assertRedirect(route('wallet.index'))
            ->assertSessionHas('status', 'Your wallet has been credited. Thank you!');

        $this->assertSame(DepositStatus::Completed, $deposit->fresh()->status);
        $this->assertSame('2.9709', (string) $user->fresh()->balance);

        $this->actingAs($user)
            ->get(route('wallet.callback', ['reference' => $deposit->gateway_reference]))
            ->assertRedirect(route('wallet.index'));

        $this->assertSame('2.9709', (string) $user->fresh()->balance);
        $this->assertSame(1, $user->transactions()->where('type', TransactionType::Deposit)->count());
    }

    public function test_successful_callback_flashes_a_snapchat_purchase_event(): void
    {
        [$user, $deposit] = $this->pendingDeposit();

        Http::fake([self::BASE.'/payment/order/verify' => $this->verifyResponse(5, 'Successful', 5000)]);

        // Real money in => a one-off Snapchat PURCHASE is flashed for the pixel
        // to fire on the wallet page, carrying the NGN paid and the reference.
        $this->actingAs($user)
            ->get(route('wallet.callback', ['reference' => $deposit->gateway_reference]))
            ->assertRedirect(route('wallet.index'))
            ->assertSessionHas('snapchat_track', 'PURCHASE')
            ->assertSessionHas('snapchat_price', 5000.0)
            ->assertSessionHas('snapchat_currency', 'NGN')
            ->assertSessionHas('snapchat_transaction_id', $deposit->gateway_reference);
    }

    public function test_checkout_return_route_with_pending_verify_credits_nothing_and_does_not_claim_success(): void
    {
        // Wrong: if the return route's message doesn't actually depend on the
        // verify outcome, a customer whose payment is still processing would
        // be told their wallet was credited when it wasn't.
        [$user, $deposit] = $this->pendingDeposit();

        Http::fake([
            self::BASE.'/payment/order/verify' => $this->verifyResponse(2, 'Pending', 5000),
        ]);

        $this->actingAs($user)
            ->get(route('wallet.callback', ['reference' => $deposit->gateway_reference]))
            ->assertRedirect(route('wallet.index'))
            ->assertSessionHas('status', 'Your payment is still being confirmed, we will credit your wallet automatically once it clears.');

        $this->assertSame(DepositStatus::Pending, $deposit->fresh()->status);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
    }

    public function test_checkout_return_route_refuses_a_deposit_belonging_to_another_user(): void
    {
        // Wrong: if the return route confirmed/credited without checking
        // deposit ownership, any authenticated user could type another
        // customer's reference into the URL and trigger (or learn the
        // outcome of) their payment confirmation.
        [, $deposit] = $this->pendingDeposit();
        $intruder = User::factory()->create(['email_verified_at' => now()]);

        // No Http::fake, preventStrayRequests would fail if TransactPay were
        // hit; the ownership check must short-circuit before any verify call.
        $this->actingAs($intruder)
            ->get(route('wallet.callback', ['reference' => $deposit->gateway_reference]))
            ->assertForbidden();

        Http::assertNothingSent();
        $this->assertSame(DepositStatus::Pending, $deposit->fresh()->status);
    }

    public function test_a_user_who_already_has_a_phone_is_not_asked_for_one_again(): void
    {
        // Wrong: if the form still shows/requires the phone field for a user
        // who already has one on file, or the controller still requires it in
        // the POST payload, a returning customer is asked to re-enter
        // information we already collected and persisted.
        Http::fake([
            self::BASE.'/payment/create' => Http::response([
                'isSuccess' => true,
                'redirectUrl' => 'https://payment-link.transactpay.ai/payment/checkout/HOSTED3',
            ]),
        ]);

        $user = User::factory()->create(['phone' => '08012345678']);

        $this->actingAs($user)->get(route('wallet.index'))
            ->assertOk()
            ->assertDontSee('name="phone"', false);

        $this->actingAs($user)->post(route('wallet.deposit'), ['amount_ngn' => 5000])
            ->assertSessionDoesntHaveErrors('phone');

        $this->assertSame('08012345678', $user->fresh()->phone);
    }

    public function test_transfer_page_shows_account_and_polling_confirms_credit(): void
    {
        [$user, $deposit] = $this->pendingDeposit();
        $deposit->update(['meta' => [
            'account_number' => 'TRP3563212', 'account_name' => 'Transact Pay',
            'bank_name' => 'Wema Bank', 'total_ngn' => 5075,
        ]]);

        $this->actingAs($user)->get(route('wallet.transfer', $deposit))
            ->assertOk()
            ->assertSee('TRP3563212')
            ->assertSee('Wema Bank');

        Http::fake([self::BASE.'/payment/order/verify' => $this->verifyResponse(5, 'Successful', 5000)]);

        $this->actingAs($user)->getJson(route('wallet.transfer.status', $deposit))
            ->assertOk()
            ->assertJson(['status' => 'completed']);

        $this->assertSame('2.9709', (string) $user->fresh()->balance);
    }

    public function test_webhook_credits_wallet_only_after_server_side_verification(): void
    {
        [$user, $deposit] = $this->pendingDeposit();

        Http::fake([
            self::BASE.'/payment/order/verify' => $this->verifyResponse(5, 'Successful', 5000),
        ]);

        $response = $this->postJson(route('webhooks.transactpay'), $this->webhookPayload($deposit->gateway_reference));

        $response->assertOk();
        $deposit->refresh();
        $this->assertSame(DepositStatus::Completed, $deposit->status);
        $this->assertSame('2.9709', (string) $user->fresh()->balance);

        $txn = $user->transactions()->where('type', TransactionType::Deposit)->sole();
        $this->assertTrue($txn->reference->is($deposit));

        $log = WebhookLog::sole();
        $this->assertTrue($log->verified);
        $this->assertTrue($log->processed);
    }

    public function test_webhook_payload_claiming_success_is_ignored_when_verify_says_failed(): void
    {
        [$user, $deposit] = $this->pendingDeposit();

        // Verify is the trust anchor, it says Failed, so no matter what the
        // (unsigned) webhook body claims, nothing is credited.
        Http::fake([
            self::BASE.'/payment/order/verify' => $this->verifyResponse(4, 'Failed', 5000),
        ]);

        $payload = $this->webhookPayload($deposit->gateway_reference);
        $payload['data']['order']['status'] = 'Successful'; // lie in the payload

        $this->postJson(route('webhooks.transactpay'), $payload)->assertOk();

        $this->assertSame(DepositStatus::Failed, $deposit->fresh()->status);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
        $this->assertSame(0, $user->transactions()->count());

        $log = WebhookLog::sole();
        $this->assertTrue($log->verified);
        $this->assertFalse($log->processed);
    }

    public function test_pending_verification_does_not_credit(): void
    {
        [$user, $deposit] = $this->pendingDeposit();

        Http::fake([
            self::BASE.'/payment/order/verify' => $this->verifyResponse(2, 'Pending', 5000),
        ]);

        $this->postJson(route('webhooks.transactpay'), $this->webhookPayload($deposit->gateway_reference))->assertOk();

        $this->assertSame(DepositStatus::Pending, $deposit->fresh()->status);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
    }

    public function test_duplicate_webhook_never_double_credits(): void
    {
        [$user, $deposit] = $this->pendingDeposit();

        Http::fake([
            self::BASE.'/payment/order/verify' => $this->verifyResponse(5, 'Successful', 5000),
        ]);

        $payload = $this->webhookPayload($deposit->gateway_reference);
        $this->postJson(route('webhooks.transactpay'), $payload)->assertOk();
        $this->postJson(route('webhooks.transactpay'), $payload)->assertOk();

        $this->assertSame('2.9709', (string) $user->fresh()->balance);
        $this->assertSame(1, $user->transactions()->where('type', TransactionType::Deposit)->count());
    }

    public function test_amount_mismatch_blocks_credit(): void
    {
        [$user, $deposit] = $this->pendingDeposit();

        // Verified amount (4000) differs from what we recorded (5000), refuse.
        Http::fake([
            self::BASE.'/payment/order/verify' => $this->verifyResponse(5, 'Successful', 4000),
        ]);

        $this->postJson(route('webhooks.transactpay'), $this->webhookPayload($deposit->gateway_reference))->assertOk();

        $this->assertSame(DepositStatus::Pending, $deposit->fresh()->status);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
    }

    public function test_guard_credits_when_ngn_amounts_match(): void
    {
        [$user, $deposit] = $this->pendingDeposit(); // amount_ngn = 5000

        Http::fake([
            self::BASE.'/payment/order/verify' => $this->verifyResponse(5, 'Successful', 5000),
        ]);

        app(DepositService::class)->confirm($deposit->gateway_reference);

        $this->assertSame(DepositStatus::Completed, $deposit->fresh()->status);
        $this->assertSame('2.9709', (string) $user->fresh()->balance);
    }

    public function test_guard_refuses_when_ngn_amounts_mismatch(): void
    {
        [$user, $deposit] = $this->pendingDeposit(); // amount_ngn = 5000

        Http::fake([
            self::BASE.'/payment/order/verify' => $this->verifyResponse(5, 'Successful', 4000),
        ]);

        app(DepositService::class)->confirm($deposit->gateway_reference);

        $this->assertSame(DepositStatus::Pending, $deposit->fresh()->status);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
    }

    public function test_guard_is_skipped_when_verified_amount_is_null(): void
    {
        [$user, $deposit] = $this->pendingDeposit();

        // TransactPay's verify response omits `amount` entirely.
        Http::fake([
            self::BASE.'/payment/order/verify' => Http::response([
                'status' => true,
                'data' => ['order' => [
                    'statusId' => 5, 'status' => 'Successful', 'reference' => 'REF', 'currency' => 'NGN',
                ]],
            ]),
        ]);

        app(DepositService::class)->confirm($deposit->gateway_reference);

        $this->assertSame(DepositStatus::Completed, $deposit->fresh()->status);
        $this->assertSame('2.9709', (string) $user->fresh()->balance);
    }

    public function test_guard_is_skipped_when_amount_ngn_is_null(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);

        // A non-NGN-rail deposit (e.g. crypto): no NGN leg at all.
        $deposit = $user->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'REF-'.strtoupper(\Illuminate\Support\Str::random(12)),
            'amount_ngn' => null,
            'fee_ngn' => 0,
            'net_amount_ngn' => null,
            'rate_applied' => null,
            'amount_usd' => 50,
            'method' => DepositMethod::Crypto,
            'status' => DepositStatus::Pending,
        ]);

        // Verified amount (4000) would mismatch any real NGN figure, but
        // there is none to check for this deposit, the NGN guard must not
        // run, and the credit must go through on the USD amount.
        Http::fake([
            self::BASE.'/payment/order/verify' => $this->verifyResponse(5, 'Successful', 4000),
        ]);

        app(DepositService::class)->confirm($deposit->gateway_reference);

        $this->assertSame(DepositStatus::Completed, $deposit->fresh()->status);
        $this->assertSame('50.0000', (string) $user->fresh()->balance);
    }

    public function test_deposit_history_shows_usd_for_a_null_ngn_deposit_and_ngn_unchanged_for_a_normal_one(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $user->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'REF-NGNROW',
            'amount_ngn' => 5000, 'fee_ngn' => 0, 'net_amount_ngn' => 5000,
            'rate_applied' => 1428, 'amount_usd' => 3.5014,
            'method' => DepositMethod::BankTransfer, 'status' => DepositStatus::Completed,
        ]);

        // Non-NGN rail (e.g. crypto): no NGN leg at all.
        $user->deposits()->create([
            'gateway' => 'nowpayments',
            'gateway_reference' => 'REF-CRYPTOROW',
            'amount_ngn' => null, 'fee_ngn' => 0, 'net_amount_ngn' => null, 'rate_applied' => null,
            'amount_usd' => 50, 'method' => DepositMethod::Crypto, 'status' => DepositStatus::Completed,
        ]);

        $content = $this->actingAs($user)->get(route('deposits.index'))
            ->assertOk()
            ->getContent();

        $ngnRow = substr($content, strpos($content, 'REF-NGNROW'), 800);
        $this->assertStringContainsString('₦5,000.00', $ngnRow);

        $cryptoRow = substr($content, strpos($content, 'REF-CRYPTOROW'), 800);
        $this->assertStringContainsString('$50.00', $cryptoRow);
        $this->assertStringNotContainsString('₦0.00', $cryptoRow);
    }

    /**
     * The view's status pill used to be a `match` with no default arm
     * covering only Completed/Pending/Failed, a customer with a
     * PartiallyPaid, Expired, or Refunded deposit got an UnhandledMatchError
     * (a 500) just from opening their own deposit history. If that
     * regresses, this request stops returning 200.
     */
    public function test_deposit_history_does_not_crash_for_non_crediting_statuses(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $make = fn (string $ref, DepositStatus $status) => $user->deposits()->create([
            'gateway' => 'nowpayments', 'gateway_reference' => $ref,
            'amount_ngn' => null, 'fee_ngn' => 0, 'net_amount_ngn' => null, 'rate_applied' => null,
            'amount_usd' => 10, 'method' => DepositMethod::Crypto, 'status' => $status,
        ]);
        $make('REF-PARTIALROW', DepositStatus::PartiallyPaid);
        $make('REF-EXPIREDROW', DepositStatus::Expired);
        $make('REF-REFUNDEDROW', DepositStatus::Refunded);

        $content = $this->actingAs($user)->get(route('deposits.index'))
            ->assertOk()
            ->getContent();

        $partialRow = substr($content, strpos($content, 'REF-PARTIALROW'), 800);
        $this->assertStringContainsString('Partially Paid', $partialRow);

        $expiredRow = substr($content, strpos($content, 'REF-EXPIREDROW'), 800);
        $this->assertStringContainsString('Expired', $expiredRow);

        $refundedRow = substr($content, strpos($content, 'REF-REFUNDEDROW'), 800);
        $this->assertStringContainsString('Refunded', $refundedRow);
    }

    public function test_webhook_for_unknown_reference_is_logged_but_makes_no_api_call(): void
    {
        // No Http::fake, preventStrayRequests would fail if verify were called.
        $this->postJson(route('webhooks.transactpay'), $this->webhookPayload('REF-DOESNOTEXIST'))->assertOk();

        $log = WebhookLog::sole();
        $this->assertFalse($log->verified);
        $this->assertFalse($log->processed);
        $this->assertSame(0, Deposit::count());
    }

    /** @return array{0: User, 1: Deposit} */
    private function pendingDeposit(): array
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);

        $deposit = $user->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'REF-'.strtoupper(\Illuminate\Support\Str::random(12)),
            'amount_ngn' => 5000,
            'fee_ngn' => 0,
            'net_amount_ngn' => 5000,
            'rate_applied' => 1683,
            'amount_usd' => 2.9709,
            'method' => DepositMethod::Card,
            'status' => DepositStatus::Pending,
        ]);

        return [$user, $deposit];
    }

    private function verifyResponse(int $statusId, string $status, float $amount): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response([
            'status' => true,
            'data' => ['order' => [
                'statusId' => $statusId,
                'status' => $status,
                'reference' => 'REF',
                'amount' => $amount,
                'currency' => 'NGN',
            ]],
        ]);
    }

    /** @return array<string, mixed> */
    private function webhookPayload(string $reference): array
    {
        return ['data' => ['order' => ['reference' => $reference, 'status' => 'Successful']]];
    }
}
