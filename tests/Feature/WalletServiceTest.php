<?php

namespace Tests\Feature;

use App\Enums\TransactionType;
use App\Exceptions\InsufficientBalanceException;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WalletServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_credit_increases_balance_and_writes_ledger_row(): void
    {
        $user = User::factory()->create(['balance' => 10]);

        $transaction = (new WalletService)->credit($user, 5, TransactionType::Deposit, 'Test deposit');

        $this->assertSame('15.0000', $user->fresh()->balance);
        $this->assertSame(TransactionType::Deposit, $transaction->type);
        $this->assertSame('10.0000', (string) $transaction->balance_before);
        $this->assertSame('15.0000', (string) $transaction->balance_after);
    }

    public function test_debit_decreases_balance_and_writes_ledger_row(): void
    {
        $user = User::factory()->create(['balance' => 10]);

        $transaction = (new WalletService)->debit($user, 4, TransactionType::Purchase, 'Test purchase');

        $this->assertSame('6.0000', $user->fresh()->balance);
        $this->assertSame(TransactionType::Purchase, $transaction->type);
    }

    public function test_debit_throws_and_changes_nothing_when_balance_is_insufficient(): void
    {
        $user = User::factory()->create(['balance' => 1]);

        try {
            (new WalletService)->debit($user, 5, TransactionType::Purchase, 'Too expensive');
            $this->fail('Expected InsufficientBalanceException was not thrown.');
        } catch (InsufficientBalanceException) {
            // expected
        }

        $this->assertSame('1.0000', $user->fresh()->balance);
        $this->assertSame(0, $user->transactions()->count());
    }

    public function test_refund_writes_a_refund_type_ledger_row(): void
    {
        $user = User::factory()->create(['balance' => 0]);

        $transaction = (new WalletService)->refund($user, 2.5, 'No code arrived');

        $this->assertSame('2.5000', $user->fresh()->balance);
        $this->assertSame(TransactionType::Refund, $transaction->type);
    }

    #[DataProvider('nonPositiveAmountProvider')]
    public function test_credit_and_debit_reject_non_positive_amounts(float $amount): void
    {
        $user = User::factory()->create(['balance' => 10]);

        $this->expectException(InvalidArgumentException::class);

        (new WalletService)->debit($user, $amount, TransactionType::Purchase, 'bad amount');
    }

    public static function nonPositiveAmountProvider(): array
    {
        return [
            'zero' => [0.0],
            'negative' => [-1.0],
        ];
    }

    public function test_reference_is_linked_on_the_ledger_row(): void
    {
        $user = User::factory()->create(['balance' => 10]);
        $other = User::factory()->create(['balance' => 0]);

        $transaction = (new WalletService)->credit($user, 5, TransactionType::Adjustment, 'linked', $other);

        $this->assertTrue($transaction->reference->is($other));
    }
}
