<?php

namespace Tests\Feature;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Deposit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Bulk delete of stale pending deposits. The single most important
 * requirement: only DepositStatus::Pending rows older than 30 days may ever
 * be deleted, enforced in the query (DepositController::resolveSelection())
 * — never only by what the UI offers, and never bypassable by a request
 * naming a Completed/recent deposit's ID directly. Never-paid pending
 * deposits have no transactions row and never touched the wallet balance,
 * so a correct delete is a true no-op everywhere except the deposits table.
 */
class AdminDepositBulkActionsTest extends TestCase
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

    private function makeDeposit(User $user, DepositStatus $status, int $ageInDays, string $ref): Deposit
    {
        $deposit = $user->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => $ref,
            'amount_ngn' => 5000, 'fee_ngn' => 0, 'net_amount_ngn' => 5000,
            'rate_applied' => 1428, 'amount_usd' => 3.5014,
            'method' => DepositMethod::BankTransfer, 'status' => $status,
        ]);

        // create() stamps created_at = now(); backdate it directly to
        // simulate a row that has genuinely sat unpaid for N days.
        $deposit->forceFill(['created_at' => now()->subDays($ageInDays)])->save();

        return $deposit->fresh();
    }

    private function applyBulkDelete(User $actor, array $depositIds)
    {
        return $this->actingAs($actor)->post(route('admin.deposits.bulk.apply'), [
            'select_mode' => 'page',
            'deposit_ids' => $depositIds,
        ]);
    }

    public function test_deletes_pending_deposits_older_than_30_days(): void
    {
        $deposit = $this->makeDeposit($this->customer(), DepositStatus::Pending, 31, 'REF-STALE1');

        $this->applyBulkDelete($this->admin(), [$deposit->id])
            ->assertRedirect(route('admin.deposits.index'));

        // Wrong: if the pending+30-day guard doesn't actually delete an
        // eligible row, this row would still exist after bulkApply().
        $this->assertModelMissing($deposit);
    }

    public function test_refuses_a_completed_deposit_even_when_its_id_is_explicitly_submitted(): void
    {
        $deposit = $this->makeDeposit($this->customer(), DepositStatus::Completed, 60, 'REF-COMPLETED');

        $this->applyBulkDelete($this->admin(), [$deposit->id])
            ->assertRedirect(route('admin.deposits.index'));

        // The critical assertion: if the status guard ever moved to the view
        // (e.g. only hiding the checkbox) instead of staying in the query,
        // a hand-crafted request naming this ID directly would delete it —
        // orphaning its transactions row and corrupting the P&L.
        $this->assertModelExists($deposit);
    }

    /** @return iterable<string, array{0: DepositStatus}> */
    public static function nonPendingStatusProvider(): iterable
    {
        yield 'failed' => [DepositStatus::Failed];
        yield 'expired' => [DepositStatus::Expired];
        yield 'refunded' => [DepositStatus::Refunded];
    }

    #[DataProvider('nonPendingStatusProvider')]
    public function test_refuses_non_pending_statuses_the_same_way(DepositStatus $status): void
    {
        $deposit = $this->makeDeposit($this->customer(), $status, 60, 'REF-'.strtoupper($status->value));

        $this->applyBulkDelete($this->admin(), [$deposit->id])
            ->assertRedirect(route('admin.deposits.index'));

        $this->assertModelExists($deposit);
    }

    public function test_refuses_a_pending_deposit_29_days_old(): void
    {
        $deposit = $this->makeDeposit($this->customer(), DepositStatus::Pending, 29, 'REF-RECENT');

        $this->applyBulkDelete($this->admin(), [$deposit->id])
            ->assertRedirect(route('admin.deposits.index'));

        // Wrong: an off-by-one in the age comparison (e.g. deleting anything
        // NOT younger than 29 days instead of strictly older than 30) would
        // delete a deposit that may still legitimately be paid late —
        // TransactPay and NOWPayments both allow settlement after the fact.
        $this->assertModelExists($deposit);
    }

    public function test_deleting_a_pending_deposit_leaves_balance_and_transaction_count_unchanged(): void
    {
        $customer = $this->customer();
        $customer->forceFill(['balance' => 12.5])->save();
        $deposit = $this->makeDeposit($customer, DepositStatus::Pending, 31, 'REF-NOOP');

        $transactionsBefore = $customer->transactions()->count();

        $this->applyBulkDelete($this->admin(), [$deposit->id])->assertRedirect();

        // Wrong: a never-paid deposit has no ledger row and never touched the
        // balance — if delete() ever cascaded into WalletService or the
        // transactions table (it must not, and doesn't touch either), this
        // would catch a balance/count drift.
        $this->assertSame('12.5000', (string) $customer->fresh()->balance);
        $this->assertSame($transactionsBefore, $customer->fresh()->transactions()->count());
    }

    public function test_writes_an_audit_log_entry_naming_the_count(): void
    {
        $customer = $this->customer();
        $admin = $this->admin();
        $d1 = $this->makeDeposit($customer, DepositStatus::Pending, 31, 'REF-A1');
        $d2 = $this->makeDeposit($customer, DepositStatus::Pending, 45, 'REF-A2');

        $this->applyBulkDelete($admin, [$d1->id, $d2->id])->assertRedirect();

        // Wrong: if AuditLog::record() is never called, or is called with a
        // summary that doesn't state how many rows were affected, this fails.
        $log = AuditLog::where('action', 'deposit.bulk_deleted')->sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertStringContainsString('2 pending deposit(s)', $log->subject);
    }

    public function test_apply_requires_admin(): void
    {
        $deposit = $this->makeDeposit($this->customer(), DepositStatus::Pending, 31, 'REF-FORBIDDEN');

        $this->applyBulkDelete($this->customer(), [$deposit->id])->assertForbidden();

        $this->assertModelExists($deposit);
    }
}
