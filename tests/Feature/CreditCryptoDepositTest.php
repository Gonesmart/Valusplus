<?php

namespace Tests\Feature;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use App\Enums\TransactionType;
use App\Models\Deposit;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DepositService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * DepositService::creditCrypto() — the crediting counterpart to confirm()
 * for the NOWPayments rail, deliberately its OWN method rather than a
 * branch inside confirm() (see that method's docblock for why: branching
 * one function on rail is what created the amount_ngn null trap).
 *
 * Every gate is tested in the order the method checks them: unknown
 * provider_payment_id, partially_paid, every other non-finished status,
 * the price_amount-vs-deposit amount check, then idempotent crediting.
 */
class CreditCryptoDepositTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://api.nowpayments.io';

    private function pendingCryptoDeposit(User $user, array $overrides = []): Deposit
    {
        return $user->deposits()->create(array_merge([
            'gateway' => 'nowpayments',
            'gateway_reference' => 'REF-'.strtoupper(Str::random(12)),
            'amount_usd' => 50,
            'amount_ngn' => null,
            'net_amount_ngn' => null,
            'rate_applied' => null,
            'fee_ngn' => 0,
            'method' => DepositMethod::Crypto,
            'status' => DepositStatus::Pending,
            'provider_payment_id' => '123456789',
            'pay_currency' => 'btc',
            'pay_address' => 'address',
            'pay_amount' => 0.001,
        ], $overrides));
    }

    /**
     * The safety net for a createPayment() timeout that left a live pay
     * address with no Deposit row: no HTTP call is made at all (there is
     * nothing to re-verify against), and nothing is credited.
     */
    public function test_unknown_provider_payment_id_returns_null_and_makes_no_http_call(): void
    {
        Http::fake();

        $result = app(DepositService::class)->creditCrypto('does-not-exist');

        $this->assertNull($result);
        Http::assertNothingSent();
        $this->assertSame(0, Deposit::count());
    }

    /**
     * partially_paid is not failed (the user sent something) but is
     * emphatically not a completed payment — no credit, no auto-refund.
     */
    public function test_partially_paid_status_is_recorded_and_does_not_credit(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);
        $deposit = $this->pendingCryptoDeposit($user);

        Http::fake([
            self::BASE.'/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'partially_paid',
                'price_amount' => 50,
            ], 200),
        ]);

        app(DepositService::class)->creditCrypto('123456789');

        $deposit->refresh();
        $this->assertSame(DepositStatus::PartiallyPaid, $deposit->status);
        $this->assertSame('partially_paid', $deposit->meta['nowpayments_status']);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
        $this->assertSame(0, Transaction::count());
    }

    /**
     * Every non-finished, non-partially_paid status (waiting here) records
     * the raw status and stops — no credit. The deposit stays Pending: the
     * status column has no dedicated value for "waiting", so it is not
     * force-mapped onto an inaccurate one.
     */
    public function test_a_waiting_status_is_recorded_and_does_not_credit(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);
        $deposit = $this->pendingCryptoDeposit($user);

        Http::fake([
            self::BASE.'/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'waiting',
                'price_amount' => 50,
            ], 200),
        ]);

        app(DepositService::class)->creditCrypto('123456789');

        $deposit->refresh();
        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame('waiting', $deposit->meta['nowpayments_status']);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
        $this->assertSame(0, Transaction::count());
    }

    /**
     * `failed` is the one non-finished status with a dedicated column
     * value — it maps onto DepositStatus::Failed rather than staying
     * Pending or living only in meta.
     */
    public function test_a_failed_status_maps_onto_the_failed_column_value(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);
        $deposit = $this->pendingCryptoDeposit($user);

        Http::fake([
            self::BASE.'/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'failed',
                'price_amount' => 50,
            ], 200),
        ]);

        app(DepositService::class)->creditCrypto('123456789');

        $deposit->refresh();
        $this->assertSame(DepositStatus::Failed, $deposit->status);
        $this->assertSame('failed', $deposit->meta['nowpayments_status']);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
    }

    /**
     * `expired` is terminal (NOWPayments will never move the payment again)
     * and now has a dedicated column value — if the mapping were missing,
     * this deposit would incorrectly stay Pending forever and keep
     * inflating the admin "Pending" KPI for a payment window that's dead.
     */
    public function test_an_expired_status_maps_onto_the_expired_column_value(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);
        $deposit = $this->pendingCryptoDeposit($user);

        Http::fake([
            self::BASE.'/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'expired',
                'price_amount' => 50,
            ], 200),
        ]);

        app(DepositService::class)->creditCrypto('123456789');

        $deposit->refresh();
        $this->assertSame(DepositStatus::Expired, $deposit->status);
        $this->assertSame('expired', $deposit->meta['nowpayments_status']);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
        $this->assertSame(0, Transaction::count());
    }

    /**
     * `refunded` is likewise terminal and gets its own column value — same
     * failure mode as expired if the mapping regressed: the row would stay
     * Pending, masking that NOWPayments already returned the funds.
     */
    public function test_a_refunded_status_maps_onto_the_refunded_column_value(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);
        $deposit = $this->pendingCryptoDeposit($user);

        Http::fake([
            self::BASE.'/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'refunded',
                'price_amount' => 50,
            ], 200),
        ]);

        app(DepositService::class)->creditCrypto('123456789');

        $deposit->refresh();
        $this->assertSame(DepositStatus::Refunded, $deposit->status);
        $this->assertSame('refunded', $deposit->meta['nowpayments_status']);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
        $this->assertSame(0, Transaction::count());
    }

    /**
     * Crypto's OWN tamper guard: the gateway's price_amount must match the
     * deposit's stored amount_usd. confirm()'s NGN guard does not apply to
     * this rail at all (it is gated on amount_ngn !== null).
     */
    public function test_a_price_amount_mismatch_blocks_credit(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);
        $deposit = $this->pendingCryptoDeposit($user, ['amount_usd' => 50]);

        // Gateway says 40, we recorded 50 — refuse.
        Http::fake([
            self::BASE.'/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'finished',
                'price_amount' => 40,
            ], 200),
        ]);

        app(DepositService::class)->creditCrypto('123456789');

        $deposit->refresh();
        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
        $this->assertSame(0, Transaction::count());
    }

    /**
     * The tolerance comparison must not refuse a legitimate fractional
     * amount that matches exactly — proves the 0.005 tolerance doesn't
     * accidentally widen into rejecting good matches.
     */
    public function test_a_fractional_amount_that_matches_exactly_credits_successfully(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);
        $deposit = $this->pendingCryptoDeposit($user, ['amount_usd' => 50.10]);

        Http::fake([
            self::BASE.'/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'finished',
                'price_amount' => 50.10,
            ], 200),
        ]);

        app(DepositService::class)->creditCrypto('123456789');

        $deposit->refresh();
        $this->assertSame(DepositStatus::Completed, $deposit->status);
        $this->assertSame('50.1000', (string) $user->fresh()->balance);
    }

    /**
     * A one-cent discrepancy is well outside the 0.005 tolerance and must
     * still be refused — the tolerance exists for float noise, not for
     * genuinely different amounts.
     */
    public function test_a_one_cent_discrepancy_is_still_refused(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);
        $deposit = $this->pendingCryptoDeposit($user, ['amount_usd' => 50.10]);

        Http::fake([
            self::BASE.'/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'finished',
                'price_amount' => 50.11,
            ], 200),
        ]);

        app(DepositService::class)->creditCrypto('123456789');

        $deposit->refresh();
        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
        $this->assertSame(0, Transaction::count());
    }

    /**
     * The happy path: finished status, matching price_amount — credited,
     * using price_amount (never actually_paid/outcome_amount) as the
     * credited figure.
     */
    public function test_a_finished_status_with_a_matching_amount_credits_the_wallet(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);
        $deposit = $this->pendingCryptoDeposit($user, ['amount_usd' => 50]);

        Http::fake([
            self::BASE.'/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'finished',
                'price_amount' => 50,
                // actually_paid deliberately different from price_amount —
                // proves the credited figure is price_amount, not this.
                'actually_paid' => 49.5,
            ], 200),
        ]);

        app(DepositService::class)->creditCrypto('123456789');

        $deposit->refresh();
        $this->assertSame(DepositStatus::Completed, $deposit->status);
        $this->assertSame('50.0000', (string) $user->fresh()->balance);

        $txn = $user->transactions()->where('type', TransactionType::Deposit)->sole();
        $this->assertTrue($txn->reference->is($deposit));
        $this->assertSame(50.0, (float) $txn->amount);
    }

    /**
     * Idempotency: a second call for an already-completed deposit must not
     * credit twice. Only one Http::fake response is registered — the second
     * call's fast idempotent path (status already Completed) must not even
     * re-fetch the gateway status.
     */
    public function test_a_second_call_does_not_double_credit(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 0]);
        $deposit = $this->pendingCryptoDeposit($user, ['amount_usd' => 50]);

        Http::fake([
            self::BASE.'/v1/payment/123456789' => Http::response([
                'payment_id' => '123456789',
                'payment_status' => 'finished',
                'price_amount' => 50,
            ], 200),
        ]);

        app(DepositService::class)->creditCrypto('123456789');
        app(DepositService::class)->creditCrypto('123456789');

        $this->assertSame('50.0000', (string) $user->fresh()->balance);
        $this->assertSame(1, $user->transactions()->where('type', TransactionType::Deposit)->count());
        Http::assertSentCount(1);
    }
}
