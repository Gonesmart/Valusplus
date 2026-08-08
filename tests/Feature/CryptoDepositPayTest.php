<?php

namespace Tests\Feature;

use App\Models\Deposit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Step 3 of "Pay with crypto" — the instructions page. No status polling:
 * nothing credits this rail yet (increment 4's IPN path doesn't exist), so a
 * poller would spin forever against a permanently-pending deposit.
 */
class CryptoDepositPayTest extends TestCase
{
    use RefreshDatabase;

    private function makeCryptoDeposit(User $user, array $overrides = []): Deposit
    {
        return $user->deposits()->create(array_merge([
            'gateway' => 'nowpayments',
            'gateway_reference' => 'REF-TEST',
            'amount_usd' => 50,
            'method' => 'crypto',
            'status' => 'pending',
            'provider_payment_id' => '5745459419',
            'pay_currency' => 'usdttrc20',
            'pay_address' => 'TXYZ1234567890abcdefABCDEF',
            'pay_amount' => 50.0,
            'expiration_estimate_date' => now()->addMinutes(20),
        ], $overrides));
    }

    public function test_pay_page_404s_when_the_flag_is_off(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => false]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $deposit = $this->makeCryptoDeposit($user);

        $this->actingAs($user)->get(route('wallet.crypto.pay', $deposit))->assertNotFound();
    }

    public function test_the_address_and_pay_amount_render(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $deposit = $this->makeCryptoDeposit($user);

        $response = $this->actingAs($user)->get(route('wallet.crypto.pay', $deposit));

        $response->assertOk();
        $response->assertSee('TXYZ1234567890abcdefABCDEF');
        $response->assertSee('50.00000000');
    }

    public function test_the_qr_code_renders_as_inline_svg(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $deposit = $this->makeCryptoDeposit($user);

        $html = $this->actingAs($user)->get(route('wallet.crypto.pay', $deposit))->getContent();

        $this->assertStringContainsString('<svg', $html);
        $this->assertStringNotContainsString('<?xml', $html);
    }

    public function test_the_network_name_appears(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $deposit = $this->makeCryptoDeposit($user, ['pay_currency' => 'usdttrc20']);

        $this->actingAs($user)->get(route('wallet.crypto.pay', $deposit))
            ->assertSee('TRON (TRC-20)');
    }

    public function test_no_gateway_name_in_source(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $deposit = $this->makeCryptoDeposit($user);

        $html = $this->actingAs($user)->get(route('wallet.crypto.pay', $deposit))->getContent();

        $this->assertStringNotContainsStringIgnoringCase('nowpayments', $html);
    }

    public function test_no_polling_attribute_is_present(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $deposit = $this->makeCryptoDeposit($user);

        $html = $this->actingAs($user)->get(route('wallet.crypto.pay', $deposit))->getContent();

        $this->assertStringNotContainsString('data-transfer-poll', $html);
        $this->assertStringNotContainsString('data-order-poll', $html);
    }

    public function test_the_countdown_is_omitted_when_there_is_no_expiry(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $deposit = $this->makeCryptoDeposit($user, ['expiration_estimate_date' => null]);

        $response = $this->actingAs($user)->get(route('wallet.crypto.pay', $deposit));

        $response->assertOk();

        $html = $response->getContent();
        $this->assertStringNotContainsString('data-crypto-countdown', $html);
        $this->assertStringNotContainsString('data-expires-at', $html);
        $this->assertStringNotContainsString('data-countdown', $html);
        $response->assertDontSee('Expires in');
        $response->assertSee('TXYZ1234567890abcdefABCDEF');
    }

    public function test_a_deposit_belonging_to_another_user_is_forbidden(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $owner = User::factory()->create(['email_verified_at' => now()]);
        $intruder = User::factory()->create(['email_verified_at' => now()]);
        $deposit = $this->makeCryptoDeposit($owner);

        $this->actingAs($intruder)->get(route('wallet.crypto.pay', $deposit))->assertForbidden();
    }

    public function test_a_non_crypto_deposit_is_not_found(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $deposit = $user->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'REF-BANK',
            'amount_ngn' => 5000,
            'fee_ngn' => 0,
            'net_amount_ngn' => 5000,
            'rate_applied' => 1400,
            'amount_usd' => 3.5,
            'method' => 'bank_transfer',
            'status' => 'pending',
        ]);

        $this->actingAs($user)->get(route('wallet.crypto.pay', $deposit))->assertNotFound();
    }
}
