<?php

namespace Tests\Feature;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use App\Enums\TransactionType;
use App\Enums\UserRole;
use App\Mail\DepositApprovedMail;
use App\Models\Deposit;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Manual bank-transfer rail: the customer enters an amount, sees the admin-set
 * account, uploads a receipt, and an admin approves before ANY credit. There
 * is no gateway to re-verify, so the admin approve is this rail's trust anchor,
 * and it must be idempotent (never double-credit) and refuse to credit until
 * an admin actions it.
 */
class ManualDepositTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Effective rate = 1650 * 1.02 = 1683 (mirrors DepositFlowTest).
        Setting::set('usd_ngn_rate', '1650');
        Setting::set('usd_ngn_buffer_percent', '2');
        Setting::set('manual_deposit_enabled', '1');
        Setting::set('manual_bank_name', 'OPay');
        Setting::set('manual_account_number', '8012345678');
        Setting::set('manual_account_name', 'Valusplus Ltd');
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => UserRole::User, 'email_verified_at' => now(), 'balance' => 0]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
    }

    public function test_full_flow_credits_only_after_admin_approves(): void
    {
        Storage::fake('local');
        $user = $this->customer();

        // 1. Customer starts a manual deposit.
        $this->actingAs($user)->post(route('wallet.manual.store'), ['amount_ngn' => 5000])
            ->assertRedirect();

        $deposit = Deposit::sole();
        $this->assertSame(DepositMethod::ManualTransfer, $deposit->method);
        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame('5000.00', (string) $deposit->amount_ngn);
        $this->assertSame('1683.0000', (string) $deposit->rate_applied);
        $this->assertSame('2.9709', (string) $deposit->amount_usd);
        // Nothing credited yet.
        $this->assertSame('0.0000', (string) $user->fresh()->balance);

        // Instructions page shows the admin-set account.
        $this->actingAs($user)->get(route('wallet.manual.show', $deposit))
            ->assertOk()->assertSee('8012345678')->assertSee('OPay');

        // 2. Customer uploads a receipt (still pending, no credit).
        $this->actingAs($user)->post(route('wallet.manual.receipt.upload', $deposit), [
            'receipt' => UploadedFile::fake()->image('receipt.png'),
        ])->assertRedirect();

        $deposit->refresh();
        $this->assertTrue($deposit->hasReceipt());
        Storage::disk('local')->assertExists($deposit->receipt_path);
        $this->assertSame(DepositStatus::Pending, $deposit->status);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);

        // 3. Admin approves, wallet credited exactly once.
        $this->actingAs($this->admin())->post(route('admin.deposits.approve', $deposit))
            ->assertRedirect();

        $deposit->refresh();
        $this->assertSame(DepositStatus::Completed, $deposit->status);
        $this->assertNotNull($deposit->reviewed_at);
        $this->assertSame('2.9709', (string) $user->fresh()->balance);
        $this->assertSame(1, $user->transactions()->where('type', TransactionType::Deposit)->count());
    }

    public function test_approving_twice_never_double_credits(): void
    {
        $user = $this->customer();
        $deposit = $this->pendingManual($user);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.deposits.approve', $deposit))->assertRedirect();
        $this->actingAs($admin)->post(route('admin.deposits.approve', $deposit))->assertRedirect();

        $this->assertSame('2.9709', (string) $user->fresh()->balance);
        $this->assertSame(1, $user->transactions()->where('type', TransactionType::Deposit)->count());
    }

    public function test_approving_emails_the_customer_a_confirmation(): void
    {
        Mail::fake();
        $user = $this->customer();
        $deposit = $this->pendingManual($user);

        $this->actingAs($this->admin())->post(route('admin.deposits.approve', $deposit))->assertRedirect();

        Mail::assertSent(DepositApprovedMail::class, fn ($m) => $m->hasTo($user->email) && $m->deposit->is($deposit));
    }

    public function test_approving_an_already_completed_deposit_does_not_email(): void
    {
        Mail::fake();
        $user = $this->customer();
        // Already credited before this request: the transition has passed, so
        // the guard (!$wasCompleted) must suppress the email.
        $deposit = $this->pendingManual($user);
        $deposit->update(['status' => DepositStatus::Completed, 'reviewed_at' => now()]);

        $this->actingAs($this->admin())->post(route('admin.deposits.approve', $deposit))->assertRedirect();

        Mail::assertNotSent(DepositApprovedMail::class);
    }

    public function test_rejecting_does_not_email_a_confirmation(): void
    {
        Mail::fake();
        $user = $this->customer();
        $deposit = $this->pendingManual($user);

        $this->actingAs($this->admin())->post(route('admin.deposits.reject', $deposit), ['reason' => 'Receipt unreadable'])
            ->assertRedirect();

        Mail::assertNotSent(DepositApprovedMail::class);
    }

    public function test_rejecting_closes_the_deposit_without_crediting(): void
    {
        $user = $this->customer();
        $deposit = $this->pendingManual($user);

        $this->actingAs($this->admin())->post(route('admin.deposits.reject', $deposit), ['reason' => 'Receipt unreadable'])
            ->assertRedirect();

        $deposit->refresh();
        $this->assertSame(DepositStatus::Failed, $deposit->status);
        $this->assertSame('Receipt unreadable', $deposit->meta['rejection_reason']);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
        $this->assertSame(0, $user->transactions()->count());
    }

    public function test_manual_entry_routes_404_when_disabled(): void
    {
        Setting::set('manual_deposit_enabled', '0');
        $user = $this->customer();

        $this->actingAs($user)->get(route('wallet.manual.create'))->assertNotFound();
        $this->actingAs($user)->post(route('wallet.manual.store'), ['amount_ngn' => 5000])->assertNotFound();
        $this->assertSame(0, Deposit::count());
    }

    public function test_receipt_is_private_to_owner_and_admin(): void
    {
        Storage::fake('local');
        $user = $this->customer();
        $deposit = $this->pendingManual($user);

        $this->actingAs($user)->post(route('wallet.manual.receipt.upload', $deposit), [
            'receipt' => UploadedFile::fake()->image('receipt.png'),
        ])->assertRedirect();

        // Owner can view.
        $this->actingAs($user)->get(route('wallet.manual.receipt', $deposit))->assertOk();
        // Admin can view.
        $this->actingAs($this->admin())->get(route('wallet.manual.receipt', $deposit))->assertOk();
        // A stranger cannot.
        $this->actingAs($this->customer())->get(route('wallet.manual.receipt', $deposit))->assertForbidden();
    }

    public function test_a_non_admin_cannot_approve(): void
    {
        $user = $this->customer();
        $deposit = $this->pendingManual($user);

        $this->actingAs($this->customer())->post(route('admin.deposits.approve', $deposit))->assertForbidden();
        $this->assertSame(DepositStatus::Pending, $deposit->fresh()->status);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
    }

    public function test_approve_refuses_a_gateway_deposit(): void
    {
        // A TransactPay deposit must never be credited through the manual
        // approve path, it has to go through confirm()'s server-side verify.
        $user = $this->customer();
        $deposit = $user->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => 'REF-GATEWAY1',
            'amount_ngn' => 5000, 'fee_ngn' => 0, 'net_amount_ngn' => 5000,
            'rate_applied' => 1683, 'amount_usd' => 2.9709,
            'method' => DepositMethod::BankTransfer, 'status' => DepositStatus::Pending,
        ]);

        $this->actingAs($this->admin())->post(route('admin.deposits.approve', $deposit))->assertNotFound();
        $this->assertSame(DepositStatus::Pending, $deposit->fresh()->status);
        $this->assertSame('0.0000', (string) $user->fresh()->balance);
    }

    private function pendingManual(User $user): Deposit
    {
        return $user->deposits()->create([
            'gateway' => 'manual',
            'gateway_reference' => 'REF-'.strtoupper(\Illuminate\Support\Str::random(12)),
            'amount_ngn' => 5000, 'fee_ngn' => 0, 'net_amount_ngn' => 5000,
            'rate_applied' => 1683, 'amount_usd' => 2.9709,
            'method' => DepositMethod::ManualTransfer, 'status' => DepositStatus::Pending,
        ]);
    }
}
