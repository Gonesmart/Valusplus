<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\DepositService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * LOCAL/DEV ONLY. Runs the real TransactPay deposit lifecycle end-to-end
 * (initiateHostedCheckout -> confirm -> server-side verify -> idempotent
 * wallet credit -> ledger row) with ONLY the two outbound TransactPay HTTP
 * calls faked. No API keys, no network, no money moves: preventStrayRequests()
 * guarantees any un-faked request throws instead of leaving the machine.
 *
 * This exercises the exact code path a real sandbox/live payment would, the
 * difference is purely that the gateway's "payment link" and "verify"
 * responses are supplied locally instead of by TransactPay. Refuses to run in
 * production so it can never fabricate a credit against real money.
 */
class SimulateDeposit extends Command
{
    protected $signature = 'deposit:simulate {email} {amount_ngn} {--fail : Simulate a FAILED payment (verify returns statusId 4) so nothing is credited}';

    protected $description = 'Simulate a TransactPay wallet deposit locally (no keys, no network, no spend).';

    public function handle(DepositService $deposits): int
    {
        if (app()->environment('production')) {
            $this->error('deposit:simulate is disabled in production, it fabricates a gateway response.');

            return self::FAILURE;
        }

        $email = (string) $this->argument('email');
        $amountNgn = (float) $this->argument('amount_ngn');

        $user = User::where('email', $email)->first();
        if (! $user) {
            $this->error("No user with email {$email}.");

            return self::FAILURE;
        }
        if ($amountNgn <= 0) {
            $this->error('Amount must be positive.');

            return self::FAILURE;
        }

        // TransactPay's create-payment-link requires a customer mobile; give the
        // user one for the simulation if they have none (mirrors the real form,
        // which collects it and remembers it).
        if (trim((string) $user->phone) === '') {
            $user->forceFill(['phone' => '08000000000'])->save();
            $this->line("• Set a placeholder phone on {$user->email} (TransactPay requires a mobile).");
        }

        $failing = (bool) $this->option('fail');

        // The hosted-checkout create carries no card data (that lives on
        // TransactPay's page), so RSA order-encryption is irrelevant to this
        // flow and would only demand an encryption key we deliberately don't
        // have. Force it off for the simulation, matching the documented
        // default (config/services.php: encrypt_orders defaults false).
        config(['services.transactpay.encrypt_orders' => false]);

        // Any request that is NOT one of the two we fake below will throw, this
        // is the guarantee that the simulation never touches the real gateway.
        Http::preventStrayRequests();
        Http::fake([
            // 1) Hosted-checkout link creation (public-key call).
            '*/payment/create' => Http::response([
                'isSuccess' => true,
                'message' => 'Simulated payment link.',
                'redirectUrl' => 'https://sandbox.local/simulated-checkout',
            ]),
            // 2) Server-side verify (the trust anchor). statusId 5 = Successful,
            //    4 = Failed. amount/currency must match the deposit for the
            //    NGN tamper-guard in DepositService::confirm() to pass.
            '*/payment/order/verify' => Http::response([
                'status' => 'success',
                'statusCode' => '01',
                'data' => ['order' => [
                    'statusId' => $failing ? 4 : 5,
                    'status' => $failing ? 'Failed' : 'Successful',
                    'amount' => $amountNgn,
                    'currency' => 'NGN',
                ]],
            ]),
        ]);

        $balanceBefore = (float) $user->balance;

        $this->newLine();
        $this->info('Keyless TransactPay deposit simulation');
        $this->line(str_repeat('-', 48));
        $this->line("User:            {$user->email}");
        $this->line('Balance before:  $'.number_format($balanceBefore, 4).'  ('.\App\Support\Money::ngnFromUsd($balanceBefore).')');
        $this->line('Deposit amount:  '.\App\Support\Money::ngn($amountNgn));

        // Real lifecycle: create the Pending deposit, then confirm it (which
        // re-verifies server-side and credits the wallet exactly once).
        $deposit = $deposits->initiateHostedCheckout($user, $amountNgn);
        $this->line("Reference:       {$deposit->gateway_reference}  (status: {$deposit->status->value})");

        $confirmed = $deposits->confirm($deposit->gateway_reference);

        $user->refresh();
        $balanceAfter = (float) $user->balance;

        $this->line(str_repeat('-', 48));
        $this->line('Deposit status:  '.$confirmed->status->value);
        $this->line('Balance after:   $'.number_format($balanceAfter, 4).'  ('.\App\Support\Money::ngnFromUsd($balanceAfter).')');
        $this->line('Credited:        $'.number_format($balanceAfter - $balanceBefore, 4));

        $ledger = $confirmed->transactions()->latest()->first();
        if ($ledger) {
            $this->line("Ledger row:      {$ledger->type->value}  \${$ledger->amount}  \"{$ledger->description}\"");
        }
        $this->newLine();

        if ($failing) {
            $this->warn('Simulated a FAILED payment: deposit marked failed, nothing credited (as designed).');
        } else {
            $this->info('Wallet credited via the real confirm() path. Refresh the dashboard to see it.');
        }

        return self::SUCCESS;
    }
}
