<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Step 1 of "Pay with crypto" — the coin picker. Gated entirely off by
 * config('services.nowpayments.crypto_deposits_enabled') (default false)
 * until increment 4's IPN crediting path exists; every route in the flow
 * must 404, not just render a disabled state, while the flag is off.
 */
class CryptoDepositCoinPickerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_picker_404s_when_the_flag_is_off(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => false]);

        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->get(route('wallet.crypto.coin'))->assertNotFound();
    }

    public function test_selecting_a_coin_404s_when_the_flag_is_off(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => false]);

        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->post(route('wallet.crypto.coin.select'), ['currency' => 'btc'])
            ->assertNotFound();
    }

    public function test_the_picker_renders_all_ten_coins_with_their_networks_when_enabled(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)->get(route('wallet.crypto.coin'));

        $response->assertOk();

        foreach (config('services.nowpayments.offered_currencies') as $coin) {
            $response->assertSee($coin['label']);
            $response->assertSee($coin['network']);
        }
    }

    public function test_the_page_source_never_names_the_gateway(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);

        $html = $this->actingAs($user)->get(route('wallet.crypto.coin'))->getContent();

        $this->assertStringNotContainsStringIgnoringCase('nowpayments', $html);
    }

    public function test_wallet_page_has_no_crypto_link_when_the_flag_is_off(): void
    {
        // Wrong: if the flag check on the wallet page is missing or inverted,
        // a customer would see a "Pay with crypto" link that 404s the moment
        // they click it — worse than no link at all.
        config(['services.nowpayments.crypto_deposits_enabled' => false]);

        $user = User::factory()->create(['email_verified_at' => now()]);

        $html = $this->actingAs($user)->get(route('wallet.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString(route('wallet.crypto.coin'), $html);
    }

    public function test_wallet_page_links_to_crypto_coin_picker_when_enabled_without_naming_the_gateway(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);

        $html = $this->actingAs($user)->get(route('wallet.index'))->assertOk()->getContent();

        $this->assertStringContainsString(route('wallet.crypto.coin'), $html);
        $this->assertStringNotContainsStringIgnoringCase('nowpayments', $html);
    }

    public function test_an_unknown_ticker_is_rejected_and_never_reaches_the_amount_step(): void
    {
        config(['services.nowpayments.crypto_deposits_enabled' => true]);

        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)
            ->from(route('wallet.crypto.coin'))
            ->post(route('wallet.crypto.coin.select'), ['currency' => 'dogecoin']);

        $response->assertRedirect(route('wallet.crypto.coin'));
        $response->assertSessionHasErrors('currency');
    }
}
