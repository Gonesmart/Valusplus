<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Exceptions\InsufficientBalanceException;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only place wallet balances are ever mutated. Every call locks the
 * user row for the duration of the balance check + update (never held open
 * across an external HTTP call), and every balance change writes exactly
 * one matching `transactions` ledger row — money never moves silently.
 */
class WalletService
{
    public function credit(
        User $user,
        float $amount,
        TransactionType $type,
        string $description,
        ?Model $reference = null,
    ): Transaction {
        $this->assertPositiveAmount($amount);

        return DB::transaction(function () use ($user, $amount, $type, $description, $reference) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            $balanceBefore = (float) $locked->balance;
            $balanceAfter = round($balanceBefore + $amount, 4);

            // Direct property assignment, not update()/fill() — `balance` is
            // deliberately excluded from User's fillable so it can never be
            // mass-assigned from a request.
            $locked->balance = $balanceAfter;
            $locked->save();

            return $this->writeLedgerRow($locked, $type, $amount, $balanceBefore, $balanceAfter, $description, $reference);
        });
    }

    public function debit(
        User $user,
        float $amount,
        TransactionType $type,
        string $description,
        ?Model $reference = null,
    ): Transaction {
        $this->assertPositiveAmount($amount);

        return DB::transaction(function () use ($user, $amount, $type, $description, $reference) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            $balanceBefore = (float) $locked->balance;

            if ($balanceBefore < $amount) {
                throw new InsufficientBalanceException(
                    "User {$locked->id} has insufficient balance: has {$balanceBefore}, needs {$amount}.",
                );
            }

            $balanceAfter = round($balanceBefore - $amount, 4);

            $locked->balance = $balanceAfter;
            $locked->save();

            return $this->writeLedgerRow($locked, $type, $amount, $balanceBefore, $balanceAfter, $description, $reference);
        });
    }

    /**
     * Convenience wrapper over credit() with the ledger type fixed to
     * Refund. Order-level idempotency (never double-refund the same order)
     * is the caller's responsibility — see OrderService::refundOrder(),
     * which locks the order row before ever calling this.
     */
    public function refund(User $user, float $amount, string $description, ?Model $reference = null): Transaction
    {
        return $this->credit($user, $amount, TransactionType::Refund, $description, $reference);
    }

    /**
     * Manual admin balance change. A positive amount credits, negative debits;
     * either way it's a locked, ledger-writing mutation of type Adjustment so
     * every hand-adjustment is auditable (never a silent balance edit). Throws
     * InsufficientBalanceException if a debit would overdraw.
     */
    public function adjust(User $user, float $signedAmount, string $description): Transaction
    {
        return $signedAmount >= 0
            ? $this->credit($user, $signedAmount, TransactionType::Adjustment, $description)
            : $this->debit($user, abs($signedAmount), TransactionType::Adjustment, $description);
    }

    private function writeLedgerRow(
        User $user,
        TransactionType $type,
        float $amount,
        float $balanceBefore,
        float $balanceAfter,
        string $description,
        ?Model $reference,
    ): Transaction {
        $transaction = new Transaction([
            'user_id' => $user->id,
            'type' => $type,
            'amount' => $amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'description' => $description,
        ]);

        if ($reference !== null) {
            $transaction->reference()->associate($reference);
        }

        $transaction->save();

        return $transaction;
    }

    private function assertPositiveAmount(float $amount): void
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException("Amount must be positive, got {$amount}.");
        }
    }
}
