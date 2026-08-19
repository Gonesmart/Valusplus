<?php

namespace Tests\Feature;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => UserRole::User, 'email_verified_at' => now()]);
    }

    public function test_non_admin_is_redirected_from_admin_area_to_their_dashboard(): void
    {
        $this->actingAs($this->customer())->get('/admin')->assertRedirect(route('dashboard'));
        $this->actingAs($this->customer())->get(route('admin.settings.edit'))->assertRedirect(route('dashboard'));
    }

    public function test_guest_is_redirected_from_admin_area(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_admin_can_view_dashboard_and_settings(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Overview');
        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk()->assertSee('Exchange Rate');
    }

    public function test_settings_update_persists_and_busts_cache(): void
    {
        Setting::set('usd_ngn_rate', '1400');

        $this->actingAs($this->admin())->put(route('admin.settings.update'), [
            'usd_ngn_rate' => '1500',
            'usd_ngn_buffer_percent' => '3',
            'default_markup_percentage' => '30',
            'site_name' => 'DeraAuth',
        ])->assertRedirect(route('admin.settings.edit'));

        $this->assertSame('1500', Setting::get('usd_ngn_rate'));
        $this->assertSame('3', Setting::get('usd_ngn_buffer_percent'));
        $this->assertSame('30', Setting::get('default_markup_percentage'));
    }

    public function test_manual_balance_adjustment_goes_through_wallet_service_and_writes_ledger(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $customer->forceFill(['balance' => 10])->save();

        // Admin enters NAIRA; effective rate 1000 => ₦5,250 credits $5.25.
        Setting::set('usd_ngn_rate', '1000');
        Setting::set('usd_ngn_buffer_percent', '0');

        $this->actingAs($admin)->post(route('admin.users.adjust', $customer), [
            'amount_ngn' => '5250',
            'note' => 'goodwill credit',
        ])->assertRedirect();

        $this->assertSame('15.2500', (string) $customer->fresh()->balance);

        $txn = $customer->transactions()->where('type', TransactionType::Adjustment)->sole();
        $this->assertSame('5.2500', (string) $txn->amount);
        $this->assertStringContainsString('goodwill credit', $txn->description);
        $this->assertStringContainsString($admin->name, $txn->description); // audited: who did it
        $this->assertStringContainsString('5,250', $txn->description); // the NGN the admin entered
    }

    public function test_negative_adjustment_debits_and_is_blocked_when_it_would_overdraw(): void
    {
        $admin = $this->admin();
        $customer = $this->customer();
        $customer->forceFill(['balance' => 2])->save();

        Setting::set('usd_ngn_rate', '1000');
        Setting::set('usd_ngn_buffer_percent', '0');

        // Overdraw attempt (₦-5,000 => -$5), refused, balance untouched, no ledger row.
        $this->actingAs($admin)->post(route('admin.users.adjust', $customer), [
            'amount_ngn' => '-5000',
            'note' => 'clawback',
        ])->assertRedirect();

        $this->assertSame('2.0000', (string) $customer->fresh()->balance);
        $this->assertSame(0, $customer->transactions()->count());
    }

    public function test_admin_deposit_verify_uses_server_side_verify_and_does_not_credit_blindly(): void
    {
        config([
            'services.transactpay.base_url' => 'https://payment-api-service.transactpay.ai',
            'services.transactpay.encrypt_orders' => false,
        ]);
        Setting::set('usd_ngn_rate', '1400');
        Setting::set('usd_ngn_buffer_percent', '2');

        $customer = $this->customer();
        $customer->forceFill(['balance' => 0])->save();
        $deposit = $customer->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'REF-ADMINVERIFY',
            'amount_ngn' => 5000, 'fee_ngn' => 0, 'net_amount_ngn' => 5000,
            'rate_applied' => 1428, 'amount_usd' => 3.5014,
            'method' => DepositMethod::BankTransfer, 'status' => DepositStatus::Pending,
        ]);

        // Gateway says the order is still pending, admin verify must NOT credit.
        Http::fake([
            'payment-api-service.transactpay.ai/payment/order/verify' => Http::response([
                'status' => 'success', 'statusCode' => '01',
                'data' => ['order' => ['statusId' => 2, 'status' => 'Pending', 'reference' => 'REF-ADMINVERIFY', 'amount' => 5000]],
            ]),
        ]);

        $this->actingAs($this->admin())->post(route('admin.deposits.verify', $deposit))->assertRedirect();

        $this->assertSame(DepositStatus::Pending, $deposit->fresh()->status);
        $this->assertSame('0.0000', (string) $customer->fresh()->balance);
    }

    /**
     * The recovery path if a crypto IPN is ever missed: admin Verify on a
     * NOWPayments deposit must route through creditCrypto() (re-verify by
     * provider_payment_id against the crypto rail), NOT confirm() (TransactPay).
     * preventStrayRequests() proves it never touches the TransactPay verify
     * endpoint, only the NOWPayments payment-status one.
     */
    public function test_admin_verify_credits_a_crypto_deposit_via_the_crypto_rail(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.nowpayments.io/v1/payment/np-987' => Http::response([
                'payment_id' => 'np-987',
                'payment_status' => 'finished',
                'price_amount' => 20,
            ], 200),
        ]);

        $customer = $this->customer();
        $customer->forceFill(['balance' => 0])->save();
        $deposit = $customer->deposits()->create([
            'gateway' => 'nowpayments',
            'gateway_reference' => 'REF-CRYPTOVERIFY',
            'amount_usd' => 20, 'amount_ngn' => null, 'net_amount_ngn' => null,
            'rate_applied' => null, 'fee_ngn' => 0,
            'method' => DepositMethod::Crypto, 'status' => DepositStatus::Pending,
            'provider_payment_id' => 'np-987', 'pay_currency' => 'btc',
            'pay_address' => 'addr', 'pay_amount' => 0.0004,
        ]);

        $this->actingAs($this->admin())->post(route('admin.deposits.verify', $deposit))->assertRedirect();

        $this->assertSame(DepositStatus::Completed, $deposit->fresh()->status);
        $this->assertSame('20.0000', (string) $customer->fresh()->balance);
        $this->assertSame(1, $customer->transactions()->where('type', TransactionType::Deposit)->count());
    }

    /**
     * Crypto verify must still refuse to credit when the gateway has not
     * confirmed the payment (waiting), same trust anchor, just not finished.
     */
    public function test_admin_verify_does_not_credit_an_unconfirmed_crypto_deposit(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.nowpayments.io/v1/payment/np-654' => Http::response([
                'payment_id' => 'np-654',
                'payment_status' => 'waiting',
                'price_amount' => 20,
            ], 200),
        ]);

        $customer = $this->customer();
        $customer->forceFill(['balance' => 0])->save();
        $deposit = $customer->deposits()->create([
            'gateway' => 'nowpayments',
            'gateway_reference' => 'REF-CRYPTOWAIT',
            'amount_usd' => 20, 'amount_ngn' => null, 'net_amount_ngn' => null,
            'rate_applied' => null, 'fee_ngn' => 0,
            'method' => DepositMethod::Crypto, 'status' => DepositStatus::Pending,
            'provider_payment_id' => 'np-654', 'pay_currency' => 'btc',
            'pay_address' => 'addr', 'pay_amount' => 0.0004,
        ]);

        $this->actingAs($this->admin())->post(route('admin.deposits.verify', $deposit))->assertRedirect();

        $this->assertSame(DepositStatus::Pending, $deposit->fresh()->status);
        $this->assertSame('0.0000', (string) $customer->fresh()->balance);
        $this->assertSame(0, $customer->transactions()->count());
    }

    public function test_admin_deposits_list_shows_usd_for_a_null_ngn_deposit_and_ngn_unchanged_for_a_normal_one(): void
    {
        $customer = $this->customer();

        $ngnDeposit = $customer->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'REF-NGNROW',
            'amount_ngn' => 5000, 'fee_ngn' => 0, 'net_amount_ngn' => 5000,
            'rate_applied' => 1428, 'amount_usd' => 3.5014,
            'method' => DepositMethod::BankTransfer, 'status' => DepositStatus::Completed,
        ]);

        // Non-NGN rail (e.g. crypto): no NGN leg at all.
        $cryptoDeposit = $customer->deposits()->create([
            'gateway' => 'nowpayments',
            'gateway_reference' => 'REF-CRYPTOROW',
            'amount_ngn' => null, 'fee_ngn' => 0, 'net_amount_ngn' => null, 'rate_applied' => null,
            'amount_usd' => 50, 'method' => DepositMethod::Crypto, 'status' => DepositStatus::Completed,
        ]);

        $content = $this->actingAs($this->admin())->get(route('admin.deposits.index'))
            ->assertOk()
            ->getContent();

        // Scope each assertion to its own row so an unrelated "₦0.00" KPI card
        // (e.g. a zero Pending total) can't make this pass or fail for the
        // wrong reason.
        $ngnRow = substr($content, strpos($content, 'REF-NGNROW'), 800);
        $this->assertStringContainsString('₦5,000.00', $ngnRow);

        $cryptoRow = substr($content, strpos($content, 'REF-CRYPTOROW'), 800);
        $this->assertStringContainsString('$50.00', $cryptoRow);
        $this->assertStringNotContainsString('₦0.00', $cryptoRow);
    }

    /**
     * PartiallyPaid/Expired/Refunded rows previously fell into the ternary's
     * amber default and rendered the raw enum value via bare ucfirst(), a
     * literal "Partially_paid" with the underscore intact, not "Partially
     * Paid". If <x-deposit-status-badge> ever dropped a case from its match,
     * this page would throw UnhandledMatchError instead of rendering at all;
     * if it reverted to ucfirst() without the str_replace, this assertion
     * would fail on the literal underscore.
     */
    public function test_admin_deposits_list_renders_humanized_labels_for_non_crediting_statuses(): void
    {
        $customer = $this->customer();

        $make = fn (string $ref, DepositStatus $status) => $customer->deposits()->create([
            'gateway' => 'nowpayments', 'gateway_reference' => $ref,
            'amount_ngn' => null, 'fee_ngn' => 0, 'net_amount_ngn' => null, 'rate_applied' => null,
            'amount_usd' => 10, 'method' => DepositMethod::Crypto, 'status' => $status,
        ]);
        $make('REF-PARTIAL', DepositStatus::PartiallyPaid);
        $make('REF-EXPIRED', DepositStatus::Expired);
        $make('REF-REFUNDED', DepositStatus::Refunded);

        $content = $this->actingAs($this->admin())->get(route('admin.deposits.index'))
            ->assertOk()
            ->getContent();

        $partialRow = substr($content, strpos($content, 'REF-PARTIAL'), 800);
        $this->assertStringContainsString('Partially Paid', $partialRow);
        $this->assertStringNotContainsString('Partially_paid', $partialRow);

        $expiredRow = substr($content, strpos($content, 'REF-EXPIRED'), 800);
        $this->assertStringContainsString('Expired', $expiredRow);

        $refundedRow = substr($content, strpos($content, 'REF-REFUNDED'), 800);
        $this->assertStringContainsString('Refunded', $refundedRow);
    }

    /**
     * The status filter dropdown previously only offered pending/completed/
     * failed, there was no way to isolate expired rows at all. If the
     * dropdown option or the controller's status filter regressed, this
     * would return the unfiltered full list (3 rows) instead of just the 1
     * expired row.
     */
    public function test_admin_deposits_list_can_filter_by_the_new_statuses(): void
    {
        $customer = $this->customer();

        $make = fn (string $ref, DepositStatus $status) => $customer->deposits()->create([
            'gateway' => 'nowpayments', 'gateway_reference' => $ref,
            'amount_ngn' => null, 'fee_ngn' => 0, 'net_amount_ngn' => null, 'rate_applied' => null,
            'amount_usd' => 10, 'method' => DepositMethod::Crypto, 'status' => $status,
        ]);
        $make('REF-PENDINGROW', DepositStatus::Pending);
        $make('REF-EXPIREDROW', DepositStatus::Expired);
        $make('REF-REFUNDEDROW', DepositStatus::Refunded);

        $content = $this->actingAs($this->admin())
            ->get(route('admin.deposits.index', ['status' => 'expired']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('REF-EXPIREDROW', $content);
        $this->assertStringNotContainsString('REF-PENDINGROW', $content);
        $this->assertStringNotContainsString('REF-REFUNDEDROW', $content);
    }

    public function test_admin_user_detail_shows_usd_for_a_null_ngn_deposit_and_ngn_unchanged_for_a_normal_one(): void
    {
        $customer = $this->customer();

        $customer->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'REF-NGNROW',
            'amount_ngn' => 5000, 'fee_ngn' => 0, 'net_amount_ngn' => 5000,
            'rate_applied' => 1428, 'amount_usd' => 3.5014,
            'method' => DepositMethod::BankTransfer, 'status' => DepositStatus::Completed,
        ]);

        $customer->deposits()->create([
            'gateway' => 'nowpayments',
            'gateway_reference' => 'REF-CRYPTOROW',
            'amount_ngn' => null, 'fee_ngn' => 0, 'net_amount_ngn' => null, 'rate_applied' => null,
            'amount_usd' => 50, 'method' => DepositMethod::Crypto, 'status' => DepositStatus::Completed,
        ]);

        $content = $this->actingAs($this->admin())->get(route('admin.users.show', $customer))
            ->assertOk()
            ->getContent();

        $ngnRow = substr($content, strpos($content, 'REF-NGNROW'), 800);
        $this->assertStringContainsString('₦5,000.00', $ngnRow);

        $cryptoRow = substr($content, strpos($content, 'REF-CRYPTOROW'), 800);
        $this->assertStringContainsString('$50.00', $cryptoRow);
        $this->assertStringNotContainsString('₦0.00', $cryptoRow);
    }

    /**
     * The user-detail deposits table shares the same badge fix as the admin
     * deposits list. If it still had its own un-updated ternary/bare
     * ucfirst(), this page would render "Partially_paid" with the raw
     * underscore for a PartiallyPaid row.
     */
    public function test_admin_user_detail_renders_humanized_label_for_a_partially_paid_deposit(): void
    {
        $customer = $this->customer();

        $customer->deposits()->create([
            'gateway' => 'nowpayments', 'gateway_reference' => 'REF-PARTIALROW',
            'amount_ngn' => null, 'fee_ngn' => 0, 'net_amount_ngn' => null, 'rate_applied' => null,
            'amount_usd' => 10, 'method' => DepositMethod::Crypto, 'status' => DepositStatus::PartiallyPaid,
        ]);

        $content = $this->actingAs($this->admin())->get(route('admin.users.show', $customer))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Partially Paid', $content);
        $this->assertStringNotContainsString('Partially_paid', $content);
    }
}
