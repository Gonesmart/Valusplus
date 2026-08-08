<?php

namespace Tests\Feature;

use App\Models\Deposit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Step 2 of "Pay with crypto" — amount entry. The floor shown/enforced comes
 * from DepositService::effectiveMinimumDepositUsd() only, which means every
 * request in here hits /v1/min-amount — the flaky NOWPayments endpoint. Its
 * two failure modes are deliberately different: InvalidArgumentException
 * (below the floor — the message already names the figure) vs
 * RuntimeException (gateway unreachable — a generic retry message, never a
 * stack trace, never a fallback figure).
 */
class CryptoDepositAmountTest extends TestCase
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
                'pay_currency' => 'usdttrc20',
                'purchase_id' => '5837122679',
                'expiration_estimate_date' => '2020-12-23T15:00:22.742Z',
            ], 201),
        ];
    }

    public function test_amount_page_404s_when_the_flag_is_off(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => false]);

        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->get(route('wallet.crypto.amount', 'btc'))->assertNotFound();
        $this->actingAs($user)->post(route('wallet.crypto.amount.store', 'btc'), ['amount_usd' => 50])->assertNotFound();
    }

    public function test_an_unknown_ticker_404s(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->get(route('wallet.crypto.amount', 'dogecoin'))->assertNotFound();
        $this->actingAs($user)->post(route('wallet.crypto.amount.store', 'dogecoin'), ['amount_usd' => 50])->assertNotFound();
    }

    public function test_displayed_floor_for_usdttrc20_is_seventeen_ninety_three(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);
        Http::fake($this->fakeMinAmountResponse('usdttrc20', 0.5, 17.92335049));

        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)->get(route('wallet.crypto.amount', 'usdttrc20'));

        $response->assertOk();
        $response->assertSee('17.93');
        $this->assertStringNotContainsStringIgnoringCase('nowpayments', $response->getContent());
    }

    public function test_displayed_floor_for_btc_is_fifteen(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);
        Http::fake($this->fakeMinAmountResponse('btc', 0.0004, 12.76145619));

        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)->get(route('wallet.crypto.amount', 'btc'));

        $response->assertOk();
        $response->assertSee('15.00');
    }

    public function test_gateway_failure_on_the_amount_page_shows_the_retry_message_with_no_stack_trace(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);
        Http::fake([
            self::BASE.'/v1/min-amount*' => Http::response(['message' => 'Internal Server Error'], 500),
        ]);

        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)->get(route('wallet.crypto.amount', 'btc'));

        $response->assertOk();
        $response->assertSee("couldn't check the minimum");
        $response->assertDontSee('RuntimeException');
        $response->assertDontSee('Stack trace');
    }

    public function test_gateway_failure_on_submit_shows_the_retry_message_and_creates_no_deposit(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);
        Http::fake([
            self::BASE.'/v1/min-amount*' => Http::response(['message' => 'Internal Server Error'], 500),
        ]);

        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)
            ->from(route('wallet.crypto.amount', 'btc'))
            ->post(route('wallet.crypto.amount.store', 'btc'), ['amount_usd' => 50]);

        $response->assertRedirect(route('wallet.crypto.amount', 'btc'));
        $response->assertSessionHas('error', "We couldn't check the minimum for that coin just now — please try again in a moment.");

        $this->assertSame(0, Deposit::count());

        // No assertSee here: on this redirect target /v1/min-amount is still faked at
        // 500, so the page renders $floorError — the same sentence as the flashed
        // error. An assertSee could not distinguish the two and would pass even if the
        // layout stopped rendering session('error'). The below-floor test covers that
        // rendering on a path where $floorError is null.
    }

    public function test_amount_below_the_floor_shows_the_floor_message_and_creates_no_deposit(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);
        Http::fake($this->fakeMinAmountResponse('usdttrc20', 0.5, 17.92335049));

        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)
            ->from(route('wallet.crypto.amount', 'usdttrc20'))
            ->post(route('wallet.crypto.amount.store', 'usdttrc20'), ['amount_usd' => 17.92]);

        $response->assertRedirect(route('wallet.crypto.amount', 'usdttrc20'));
        $response->assertSessionHas('error', 'Minimum crypto deposit is $17.93.');

        $this->assertSame(0, Deposit::count());

        $this->followRedirects($response)->assertSee('Minimum crypto deposit is $17.93.');
    }

    public function test_a_valid_amount_creates_a_deposit_and_redirects_to_the_pay_step(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);
        Http::fake($this->fakeMinAmountResponse('usdttrc20', 0.5, 17.92335049) + $this->fakeCreatePaymentResponse());

        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)->post(route('wallet.crypto.amount.store', 'usdttrc20'), ['amount_usd' => 50]);

        $this->assertSame(1, Deposit::count());
        $deposit = Deposit::sole();
        $response->assertRedirect(route('wallet.crypto.pay', $deposit));
    }
}
