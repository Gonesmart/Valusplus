<?php

namespace Tests\Feature;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use App\Models\Deposit;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DepositService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * DepositService::initiateCrypto() — the NOWPayments rail. Unlike
 * initiate() (TransactPay/NGN), the upstream payment is created BEFORE any
 * Deposit row is written, so a failed createPayment() call must leave zero
 * rows behind rather than stranding an orphaned Pending one.
 *
 * The effective minimum is resolved BEFORE createPayment() is ever called:
 * DepositService::effectiveMinimumDepositUsd() takes the greater of the
 * config('services.nowpayments.minimum_deposit_usd') business floor and the
 * live per-coin minimum from NowPaymentsService::minimumPaymentAmount()
 * (its fiatEquivalent, rounded UP to whole cents). That means every call to
 * initiateCrypto() now hits /v1/min-amount first, even on a path that used
 * to make no HTTP call at all.
 */
class InitiateCryptoDepositTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://api.nowpayments.io';

    private function fakeMinAmountResponse(string $currencyFrom, float $minAmount, float $fiatEquivalent): array
    {
        return [
            self::BASE.'/v1/min-amount*' => Http::response([
                'currency_from' => $currencyFrom,
                'currency_to' => 'usdttrc20',
                'min_amount' => $minAmount,
                'fiat_equivalent' => $fiatEquivalent,
            ], 200),
        ];
    }

    private function fakeCreatePaymentResponse(): array
    {
        return [
            self::BASE.'/v1/payment' => Http::response([
                'payment_id' => '5745459419',
                'payment_status' => 'waiting',
                'pay_address' => '3EZ2uTdVDAMFXTfc6uLDDKR6o8qKBZXVkj',
                'price_amount' => 50,
                'price_currency' => 'usd',
                'pay_amount' => 0.17070286,
                'pay_currency' => 'btc',
                'purchase_id' => '5837122679',
                'expiration_estimate_date' => '2020-12-23T15:00:22.742Z',
            ], 201),
        ];
    }

    private function assertNoCreatePaymentCallWasMade(): void
    {
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/v1/payment'));
    }

    public function test_happy_path_writes_every_column_from_the_dto(): void
    {
        // Live floor (12.76...) below the $15 business floor — the business
        // floor governs, and $50 clears it either way.
        Http::fake($this->fakeMinAmountResponse('btc', 0.0004, 12.76145619) + $this->fakeCreatePaymentResponse());

        $user = User::factory()->create(['email_verified_at' => now()]);

        $deposit = app(DepositService::class)->initiateCrypto($user, 50.0, 'btc');

        $this->assertSame('nowpayments', $deposit->gateway);
        $this->assertSame('50.0000', (string) $deposit->amount_usd);
        $this->assertNull($deposit->amount_ngn);
        $this->assertNull($deposit->net_amount_ngn);
        $this->assertNull($deposit->rate_applied);
        $this->assertSame('0.00', (string) $deposit->fee_ngn);
        $this->assertSame(DepositMethod::Crypto, $deposit->method);
        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame('5745459419', $deposit->provider_payment_id);
        $this->assertSame('btc', $deposit->pay_currency);
        $this->assertSame('3EZ2uTdVDAMFXTfc6uLDDKR6o8qKBZXVkj', $deposit->pay_address);
        $this->assertSame('0.17070286', (string) $deposit->pay_amount);
        // The datetime cast accepts NOWPayments' ISO-8601 string with no
        // manual parsing and no error — but Eloquent's default datetime
        // format is whole-second precision, so the .742ms fraction does not
        // round-trip. Asserted to the second, not via exact/microsecond
        // equality, to reflect that real (and acceptable) behavior.
        $this->assertNotNull($deposit->expiration_estimate_date);
        $this->assertSame('2020-12-23 15:00:22', $deposit->expiration_estimate_date->toDateTimeString());
        $this->assertSame('5837122679', $deposit->purchase_id);
        $this->assertNull($deposit->actually_paid);
        $this->assertNull($deposit->parent_payment_id);
    }

    public function test_amount_between_a_lower_live_floor_and_the_business_floor_is_refused_with_no_http_call(): void
    {
        // $14 is above what a live floor might turn out to be (e.g. 12.77)
        // but still below the $15 business floor. The business-floor
        // pre-check refuses it before the live figure is ever looked up —
        // no HTTP call is made at all.
        Http::fake();

        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 100]);

        $this->expectException(\InvalidArgumentException::class);

        try {
            app(DepositService::class)->initiateCrypto($user, 14.0, 'btc');
        } finally {
            Http::assertNothingSent();
            $this->assertSame(0, Deposit::count());
            $this->assertSame(0, Transaction::count());
            $this->assertSame('100.0000', (string) $user->fresh()->balance);
        }
    }

    public function test_amount_well_below_business_floor_makes_no_http_call_at_all(): void
    {
        Http::fake();

        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 100]);

        $this->expectException(\InvalidArgumentException::class);

        try {
            app(DepositService::class)->initiateCrypto($user, 5.0, 'btc');
        } finally {
            Http::assertNothingSent();
            $this->assertSame(0, Deposit::count());
            $this->assertSame(0, Transaction::count());
            $this->assertSame('100.0000', (string) $user->fresh()->balance);
        }
    }

    public function test_amount_of_exactly_fifteen_is_allowed_when_live_floor_is_lower(): void
    {
        Http::fake($this->fakeMinAmountResponse('btc', 0.0004, 12.76145619) + $this->fakeCreatePaymentResponse());

        $user = User::factory()->create(['email_verified_at' => now()]);

        $deposit = app(DepositService::class)->initiateCrypto($user, 15.0, 'btc');

        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame(1, Deposit::count());
    }

    public function test_live_minimum_above_business_floor_wins(): void
    {
        // usdttrc20 fiat_equivalent observed live on 30 July 2026: 17.92335049
        // -> ceil to 17.93, above the $15 business floor.
        Http::fake($this->fakeMinAmountResponse('usdttrc20', 0.5, 17.92335049));

        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 100]);

        $this->expectException(\InvalidArgumentException::class);

        try {
            // Above the $15 business floor but below the live floor (17.93).
            app(DepositService::class)->initiateCrypto($user, 17.0, 'usdttrc20');
        } finally {
            $this->assertNoCreatePaymentCallWasMade();
            $this->assertSame(0, Deposit::count());
            $this->assertSame(0, Transaction::count());
            $this->assertSame('100.0000', (string) $user->fresh()->balance);
        }
    }

    public function test_amount_equal_to_the_live_floor_is_accepted(): void
    {
        Http::fake($this->fakeMinAmountResponse('usdttrc20', 0.5, 17.92335049) + $this->fakeCreatePaymentResponse());

        $user = User::factory()->create(['email_verified_at' => now()]);

        $deposit = app(DepositService::class)->initiateCrypto($user, 17.93, 'usdttrc20');

        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame(1, Deposit::count());
    }

    public function test_rounding_goes_up_not_down_and_not_to_the_nearest_cent(): void
    {
        // fiat_equivalent 17.901 -> ceil(1790.1)/100 = 17.91. Rounding down,
        // or to the nearest cent, would both incorrectly land on 17.90.
        Http::fake($this->fakeMinAmountResponse('usdttrc20', 0.5, 17.901));

        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 100]);

        $this->expectException(\InvalidArgumentException::class);

        try {
            // A cent below the correctly-rounded-up floor (17.91) must be refused.
            app(DepositService::class)->initiateCrypto($user, 17.90, 'usdttrc20');
        } finally {
            $this->assertNoCreatePaymentCallWasMade();
            $this->assertSame(0, Deposit::count());
            $this->assertSame(0, Transaction::count());
            $this->assertSame('100.0000', (string) $user->fresh()->balance);
        }
    }

    public function test_the_correctly_rounded_up_floor_is_accepted(): void
    {
        Http::fake($this->fakeMinAmountResponse('usdttrc20', 0.5, 17.901) + $this->fakeCreatePaymentResponse());

        $user = User::factory()->create(['email_verified_at' => now()]);

        $deposit = app(DepositService::class)->initiateCrypto($user, 17.91, 'usdttrc20');

        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame(1, Deposit::count());
    }

    public function test_min_amount_lookup_failing_propagates_and_makes_no_create_payment_call(): void
    {
        Http::fake([
            self::BASE.'/v1/min-amount*' => Http::response(['message' => 'Internal Server Error'], 500),
        ]);

        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 100]);

        $this->expectException(\RuntimeException::class);

        try {
            app(DepositService::class)->initiateCrypto($user, 50.0, 'btc');
        } finally {
            $this->assertNoCreatePaymentCallWasMade();
            $this->assertSame(0, Deposit::count());
            $this->assertSame(0, Transaction::count());
            $this->assertSame('100.0000', (string) $user->fresh()->balance);
        }
    }

    public function test_create_payment_failing_leaves_zero_deposit_rows(): void
    {
        Http::fake($this->fakeMinAmountResponse('btc', 0.0004, 12.76145619) + [
            self::BASE.'/v1/payment' => Http::response(['message' => 'Internal Server Error'], 500),
        ]);

        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 100]);

        try {
            app(DepositService::class)->initiateCrypto($user, 50.0, 'btc');
            $this->fail('Expected createPayment() to throw.');
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame(0, Deposit::count());
        $this->assertSame(0, $user->fresh()->deposits()->count());
        $this->assertSame(0, Transaction::count());
        $this->assertSame('100.0000', (string) $user->fresh()->balance);
    }

    public function test_order_id_sent_to_nowpayments_matches_the_stored_gateway_reference(): void
    {
        Http::fake($this->fakeMinAmountResponse('btc', 0.0004, 12.76145619) + $this->fakeCreatePaymentResponse());

        $user = User::factory()->create(['email_verified_at' => now()]);

        $deposit = app(DepositService::class)->initiateCrypto($user, 50.0, 'btc');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/payment')
            && $request['order_id'] === $deposit->gateway_reference);
    }

    public function test_no_transaction_row_is_created_and_balance_is_unchanged_on_the_happy_path(): void
    {
        Http::fake($this->fakeMinAmountResponse('btc', 0.0004, 12.76145619) + $this->fakeCreatePaymentResponse());

        $user = User::factory()->create(['email_verified_at' => now(), 'balance' => 3.25]);

        app(DepositService::class)->initiateCrypto($user, 50.0, 'btc');

        $this->assertSame(0, Transaction::count());
        $this->assertSame('3.2500', (string) $user->fresh()->balance);
    }
}
