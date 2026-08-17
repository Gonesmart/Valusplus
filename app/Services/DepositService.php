<?php

namespace App\Services;

use App\Enums\DepositMethod;
use App\Enums\DepositStatus;
use App\Enums\TransactionType;
use App\Enums\WebhookSource;
use App\Models\Deposit;
use App\Models\User;
use App\Models\WebhookLog;
use App\Services\PaymentGateways\NowPaymentsService;
use App\Services\PaymentGateways\TransactPayService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Owns wallet funding via TransactPay and NOWPayments. The money-critical
 * rule (CLAUDE.md): a webhook is only a trigger, we ALWAYS re-verify
 * server-side before crediting, and crediting is idempotent (locked
 * re-check on the deposit row before every credit) so a webhook firing
 * twice can never double-credit, on either rail.
 */
class DepositService
{
    public function __construct(
        private readonly TransactPayService $gateway,
        private readonly NowPaymentsService $nowPayments,
        private readonly WalletService $wallet,
        private readonly PricingCalculator $pricing,
    ) {}

    /**
     * Start a bank-transfer deposit: create the pending deposit (locking the FX
     * rate the user saw), create + pay the TransactPay order, and stash the
     * dynamic bank-transfer account the user must send money to. Returns the
     * pending deposit; the user is then shown transfer instructions. Nothing is
     * credited here, that happens only once the transfer is verified.
     */
    public function initiate(User $user, float $amountNgn): Deposit
    {
        if ($amountNgn <= 0) {
            throw new InvalidArgumentException('Deposit amount must be positive.');
        }

        $reference = 'REF-'.strtoupper(Str::random(16));
        $rate = $this->pricing->effectiveUsdNgnRate();
        $amountUsd = $this->pricing->convertNgnToUsd($amountNgn);

        $deposit = $user->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => $reference,
            'amount_ngn' => $amountNgn,
            'fee_ngn' => 0,
            'net_amount_ngn' => $amountNgn,
            'rate_applied' => $rate,
            'amount_usd' => $amountUsd,
            'method' => DepositMethod::BankTransfer,
            'status' => DepositStatus::Pending,
        ]);

        $this->gateway->createOrder($user, $amountNgn, $reference, route('wallet.callback'));
        $pay = $this->gateway->payWithBankTransfer($reference);

        $bank = $pay['bankTransferDetails'] ?? [];
        $orderPayment = $pay['orderPayment'] ?? [];

        $accountNumber = $bank['bankAccount'] ?? null;
        if (! $accountNumber) {
            Log::warning('TransactPay bank transfer returned no account number', [
                'deposit_id' => $deposit->id,
                'keys' => array_keys($pay),
            ]);
            throw new InvalidArgumentException('Could not start the transfer. Please try again.');
        }

        $fee = (float) ($orderPayment['fee'] ?? 0);
        // Order amount + fee: what the user actually transfers. The fee is
        // TransactPay's, on top of the wallet-credit amount.
        $total = (float) ($orderPayment['totalAmount'] ?? ($amountNgn + $fee));

        $deposit->update([
            'fee_ngn' => $fee,
            'meta' => [
                'account_number' => $accountNumber,
                'account_name' => $bank['accountName'] ?? null,
                'bank_name' => $bank['bankName'] ?? null,
                'total_ngn' => $total,
            ],
        ]);

        return $deposit->refresh();
    }

    /**
     * Start a hosted-checkout deposit: a single call to TransactPay's
     * /payment/create returns a URL that lets the customer pick card / bank
     * transfer / OPay / PalmPay themselves on TransactPay's own page.
     * Mirrors initiate() in every respect that touches money, reference
     * generation, rate locking, USD conversion, deposits row shape, kept as
     * its OWN method rather than a branch inside initiate(): branching one
     * function on rail is how the amount_ngn null trap was created.
     *
     * Order of operations is the DELIBERATE OPPOSITE of initiate(), matching
     * initiateCrypto(): the upstream call happens FIRST, and the deposit row
     * is written only once that succeeds. A failed /payment/create call
     * leaves zero deposit rows, not an orphaned Pending one.
     *
     * DepositMethod has no case for "customer picks the method on the
     * gateway's own page", BankTransfer is used as the closest existing
     * label. This is a display value only, not a money-correctness field; a
     * dedicated case needs a migration and belongs with schema work, not
     * this increment.
     */
    public function initiateHostedCheckout(User $user, float $amountNgn): Deposit
    {
        if ($amountNgn <= 0) {
            throw new InvalidArgumentException('Deposit amount must be positive.');
        }

        $reference = 'REF-'.strtoupper(Str::random(16));
        $rate = $this->pricing->effectiveUsdNgnRate();
        $amountUsd = $this->pricing->convertNgnToUsd($amountNgn);

        // The reference is embedded in the redirect URL deliberately: TransactPay
        // is not documented to append one of its own on return, so callback()
        // must not depend on that behaviour to find the right deposit.
        $link = $this->gateway->createPaymentLink($user, $amountNgn, $reference, route('wallet.callback', ['reference' => $reference]));

        return $user->deposits()->create([
            'gateway' => 'transactpay',
            'gateway_reference' => $reference,
            'amount_ngn' => $amountNgn,
            'fee_ngn' => 0,
            'net_amount_ngn' => $amountNgn,
            'rate_applied' => $rate,
            'amount_usd' => $amountUsd,
            'method' => DepositMethod::BankTransfer,
            'status' => DepositStatus::Pending,
            'meta' => ['redirect_url' => $link['redirectUrl']],
        ]);
    }

    /**
     * Start a crypto deposit via NOWPayments. USD only, there is no NGN
     * leg and no FX conversion on this rail, so amount_usd is exactly what
     * a future verified credit will use; PricingCalculator is never
     * involved here.
     *
     * Order of operations is the DELIBERATE OPPOSITE of initiate(): the
     * upstream payment is created FIRST, and the Deposit row is written
     * only once that succeeds. initiate() creates its row before calling
     * payWithBankTransfer(), so a failed gateway call there stashes an
     * orphaned Pending row forever (inflating the admin Pending count).
     * That gap is not reproduced here, if createPayment() throws, it
     * propagates untouched and no row is ever written.
     *
     * Nothing is credited by this method. WalletService is never touched
     * here, crediting only happens via creditCrypto(), which re-verifies
     * server-side (NowPaymentsService::getPaymentStatus()) before crediting
     * anything. creditCrypto() is driven by the NOWPayments IPN webhook
     * (NowPaymentsWebhookController), with the admin manual Verify as the
     * recovery path if an IPN is ever missed.
     */
    public function initiateCrypto(User $user, float $amountUsd, string $payCurrency): Deposit
    {
        $businessFloor = (float) config('services.nowpayments.minimum_deposit_usd');

        // Cheap pre-check, not a second floor: effectiveMinimumDepositUsd()
        // resolves to max(businessFloor, liveFloor), which can never fall
        // below businessFloor. An amount already under it is refusable
        // without spending an HTTP call to learn a live figure that cannot
        // change the outcome. Anything that clears this still goes through
        // the resolver below, which remains the only authority on the
        // actual floor.
        if ($amountUsd < $businessFloor) {
            throw new InvalidArgumentException('Minimum crypto deposit is $'.number_format($businessFloor, 2).'.');
        }

        $minimum = $this->effectiveMinimumDepositUsd($payCurrency);

        if ($amountUsd < $minimum) {
            throw new InvalidArgumentException('Minimum crypto deposit is $'.number_format($minimum, 2).'.');
        }

        $reference = 'REF-'.strtoupper(Str::random(16));

        $payment = $this->nowPayments->createPayment(
            priceAmountUsd: $amountUsd,
            payCurrency: $payCurrency,
            orderId: $reference,
            ipnCallbackUrl: route('webhooks.nowpayments'),
        );

        return $user->deposits()->create([
            'gateway' => 'nowpayments',
            'gateway_reference' => $reference,
            'amount_usd' => $amountUsd,
            'amount_ngn' => null,
            'net_amount_ngn' => null,
            'rate_applied' => null,
            'fee_ngn' => 0,
            'method' => DepositMethod::Crypto,
            'status' => DepositStatus::Pending,
            'provider_payment_id' => $payment->paymentId,
            'pay_currency' => $payment->payCurrency,
            'pay_address' => $payment->payAddress,
            'pay_amount' => $payment->payAmount,
            'expiration_estimate_date' => $payment->expirationEstimateDate,
            'purchase_id' => $payment->purchaseId,
        ]);
    }

    /**
     * Start a manual bank-transfer deposit: the customer transfers to an
     * admin-set account (shown on the instructions page) and uploads a
     * receipt; an admin reviews it before anything is credited. Nothing is
     * credited here, and there is no gateway call, this rail's trust anchor
     * is the admin's manual approve (approveManual()), not a gateway verify.
     *
     * The FX rate is locked at creation, exactly like initiate(): the wallet
     * is credited at the rate the customer saw when they started the transfer,
     * not whatever it drifts to by the time an admin gets round to approving.
     */
    public function initiateManual(User $user, float $amountNgn): Deposit
    {
        if ($amountNgn <= 0) {
            throw new InvalidArgumentException('Deposit amount must be positive.');
        }

        $reference = 'REF-'.strtoupper(Str::random(16));
        $rate = $this->pricing->effectiveUsdNgnRate();
        $amountUsd = $this->pricing->convertNgnToUsd($amountNgn);

        return $user->deposits()->create([
            'gateway' => 'manual',
            'gateway_reference' => $reference,
            'amount_ngn' => $amountNgn,
            'fee_ngn' => 0,
            'net_amount_ngn' => $amountNgn,
            'rate_applied' => $rate,
            'amount_usd' => $amountUsd,
            'method' => DepositMethod::ManualTransfer,
            'status' => DepositStatus::Pending,
        ]);
    }

    /**
     * Store (or replace) the payment-proof screenshot on the PRIVATE disk,
     * never public, receipts carry the customer's own bank details and are
     * only ever streamed back to the uploader or an admin. Leaves the deposit
     * Pending, uploading proof is not payment; an admin still has to approve.
     */
    public function attachManualReceipt(Deposit $deposit, UploadedFile $file): Deposit
    {
        // Replace any earlier upload so a re-submission never leaves an orphan.
        if ($deposit->receipt_path) {
            Storage::disk('local')->delete($deposit->receipt_path);
        }

        $deposit->update(['receipt_path' => $file->store('receipts', 'local')]);

        return $deposit->refresh();
    }

    /**
     * Admin manual approve for the bank-transfer rail: the ONLY place a manual
     * deposit is credited. Idempotent, a lock + re-check means a double-click
     * or a concurrent approve credits the wallet at most once. Guards on
     * isManual() so this can never be pointed at a gateway deposit (which must
     * go through confirm()/creditCrypto()'s server-side verify instead).
     */
    public function approveManual(Deposit $deposit, User $admin): Deposit
    {
        if (! $deposit->isManual()) {
            throw new InvalidArgumentException('approveManual() is only for manual bank-transfer deposits.');
        }

        return DB::transaction(function () use ($deposit, $admin) {
            $locked = Deposit::whereKey($deposit->id)->lockForUpdate()->first();

            if ($locked->status === DepositStatus::Completed) {
                return $locked; // already credited, never double-credit
            }

            $locked->update([
                'status' => DepositStatus::Completed,
                'reviewed_at' => now(),
                'reviewed_by' => $admin->id,
            ]);

            $this->wallet->credit(
                user: $locked->user,
                amount: (float) $locked->amount_usd,
                type: TransactionType::Deposit,
                description: 'Wallet funding via bank transfer',
                reference: $locked,
            );

            return $locked;
        });
    }

    /**
     * Admin manual reject for the bank-transfer rail. Only a still-Pending
     * manual deposit can be rejected (a Completed one was already credited and
     * must never be silently reversed here). The reason, if given, is stored in
     * meta for the audit trail.
     */
    public function rejectManual(Deposit $deposit, User $admin, ?string $reason = null): Deposit
    {
        if (! $deposit->isManual()) {
            throw new InvalidArgumentException('rejectManual() is only for manual bank-transfer deposits.');
        }

        return DB::transaction(function () use ($deposit, $admin, $reason) {
            $locked = Deposit::whereKey($deposit->id)->lockForUpdate()->first();

            if ($locked->status !== DepositStatus::Pending) {
                return $locked;
            }

            $reason = $reason !== null ? trim($reason) : null;

            $locked->update([
                'status' => DepositStatus::Failed,
                'reviewed_at' => now(),
                'reviewed_by' => $admin->id,
                'meta' => array_merge($locked->meta ?? [], array_filter(['rejection_reason' => $reason])),
            ]);

            return $locked;
        });
    }

    /**
     * The USD floor to enforce for a crypto deposit in $payCurrency: the
     * greater of our business floor (config('services.nowpayments.
     * minimum_deposit_usd')) and NOWPayments' own live per-coin minimum,
     * read via minimumPaymentAmount()'s fiatEquivalent, the USD figure,
     * not minAmount, which is in coin units and not USD-comparable.
     *
     * The live figure is rounded UP to whole cents, never down and never to
     * the nearest cent: a floor displayed a fraction below the true minimum
     * would let a payment through into NOWPayments' partially_paid state
     * instead of being refused here. Verified live on 30 July 2026:
     * usdttrc20's fixed-rate minimum was $17.92, above the $15 business
     * floor, the live figure does win in practice, not just in theory.
     *
     * A RuntimeException from minimumPaymentAmount() propagates untouched.
     * A missing live minimum means we do not know the floor, and falling
     * back to the business floor alone would risk under-quoting it.
     *
     * Public: the deposit page reads the floor to display to the user from
     * this one definition, rather than re-deriving it from config and a
     * separate NowPaymentsService call.
     */
    public function effectiveMinimumDepositUsd(string $payCurrency): float
    {
        $businessFloor = (float) config('services.nowpayments.minimum_deposit_usd');
        $liveMinimum = $this->nowPayments->minimumPaymentAmount($payCurrency);
        $liveFloor = ceil($liveMinimum->fiatEquivalent * 100) / 100;

        return max($businessFloor, $liveFloor);
    }

    /**
     * Webhook entry point. Logs the raw payload (audit trail / dispute
     * defence), then confirms via server-side verify before crediting. The
     * webhook body itself is never trusted.
     */
    public function handleWebhook(array $payload): WebhookLog
    {
        $log = WebhookLog::create([
            'source' => WebhookSource::TransactPay,
            'payload' => $payload,
            'verified' => false,
            'processed' => false,
        ]);

        $reference = $this->extractReference($payload);

        if (! $reference) {
            Log::warning('TransactPay webhook missing a resolvable reference', ['webhook_log_id' => $log->id]);

            return $log;
        }

        $deposit = $this->confirm($reference);

        $log->update([
            // "verified" = we independently confirmed the event via the API,
            // regardless of whether it turned out successful.
            'verified' => $deposit !== null,
            // "processed" = we actually credited (or it was already credited).
            'processed' => $deposit?->status === DepositStatus::Completed,
        ]);

        return $log->refresh();
    }

    /**
     * Verify a payment server-side and credit the wallet if, and only if, * TransactPay confirms it succeeded. Safe to call repeatedly (webhook +
     * user redirect both call this); crediting happens at most once.
     */
    public function confirm(string $reference): ?Deposit
    {
        $deposit = Deposit::where('gateway_reference', $reference)->first();

        if (! $deposit) {
            Log::warning('TransactPay confirm for unknown reference', ['reference' => $reference]);

            return null;
        }

        // Fast idempotent path, already credited, no external call needed.
        if ($deposit->status === DepositStatus::Completed) {
            return $deposit;
        }

        // Trust anchor: server-side verify. Done OUTSIDE any DB lock so a slow
        // HTTP call never blocks the users table.
        $verification = $this->gateway->verifyOrder($reference);

        if ($verification->isFailed()) {
            $deposit->update(['status' => DepositStatus::Failed]);

            return $deposit;
        }

        if (! $verification->isSuccessful()) {
            // Pending / processing, leave the deposit pending for a later retry.
            return $deposit;
        }

        // NGN-rail tamper guard: compares TransactPay's verified amount against
        // the NGN amount we expected. A null amount_ngn means this deposit is
        // on a non-NGN rail (e.g. crypto), that rail must supply its own
        // amount verification before crediting; this check does not apply to it.
        if ($deposit->amount_ngn !== null && $verification->amount !== null && round($verification->amount, 2) !== round((float) $deposit->amount_ngn, 2)) {
            Log::warning('TransactPay verified amount does not match deposit', [
                'deposit_id' => $deposit->id,
                'expected_ngn' => $deposit->amount_ngn,
                'verified_ngn' => $verification->amount,
            ]);

            return $deposit;
        }

        return $this->creditOnce($deposit);
    }

    /**
     * Atomically flip the deposit to completed and credit the wallet, with a
     * lock + re-check so two concurrent confirms (webhook + redirect) credit
     * exactly once.
     */
    private function creditOnce(Deposit $deposit): Deposit
    {
        return DB::transaction(function () use ($deposit) {
            $locked = Deposit::whereKey($deposit->id)->lockForUpdate()->first();

            if ($locked->status === DepositStatus::Completed) {
                return $locked; // another request won the race
            }

            $locked->update(['status' => DepositStatus::Completed]);

            $this->wallet->credit(
                user: $locked->user,
                amount: (float) $locked->amount_usd,
                type: TransactionType::Deposit,
                description: 'Wallet funding via TransactPay',
                reference: $locked,
            );

            return $locked;
        });
    }

    /**
     * Verify a crypto (NOWPayments) payment server-side and credit the
     * wallet if, and only if, NOWPayments confirms it finished. This is
     * the crediting counterpart to confirm() for the crypto rail, kept as
     * its OWN method rather than a branch inside confirm(): branching one
     * function on rail is exactly what created the amount_ngn null trap
     * confirm()'s NGN tamper guard below has to work around. The two rails
     * have genuinely different amount checks (verified-NGN-vs-deposit there,
     * gateway price_amount-vs-deposit USD here) and genuinely different
     * status vocabularies (TransactPay's isSuccessful()/isFailed() booleans
     * vs NOWPayments' raw payment_status strings), forcing them through one
     * function would recreate that trap in a new shape.
     *
     * Looked up by provider_payment_id, NOWPayments' own payment ID, NOT
     * gateway_reference, which is our locally-generated order_id set before
     * NOWPayments ever assigns anything. A miss here (e.g. a createPayment()
     * call that timed out after NOWPayments generated a live pay address but
     * before our row was ever written) is logged and returns null without
     * crediting anything, there is no row to credit.
     *
     * getPaymentStatus() is the trust anchor: only what it returns is ever
     * used here. No caller-supplied payload (a raw IPN body, say) is trusted
     * for status or amount, see that method's own docblock.
     *
     * partially_paid is its own branch, checked before the general
     * non-finished branch below: NOWPayments does not consider it failed
     * (the user sent SOMETHING) but it is emphatically not a completed
     * payment either, no credit, no auto-refund. It is recorded and left
     * for manual review.
     *
     * Every other non-finished status records the raw status in `meta` and
     * stops, no credit. Three of them map onto a dedicated column value:
     * `failed`→Failed, `expired`→Expired, `refunded`→Refunded, all three
     * are terminal (NOWPayments will never move the payment again), so
     * leaving them as Pending would make a dead deposit indistinguishable
     * from one still genuinely awaiting payment and permanently inflate the
     * admin "Pending" KPI. `waiting`/`confirming`/`sending` (and anything
     * unrecognized) are genuinely still in-flight, those correctly stay
     * whatever the deposit's current status already is, not forced onto one.
     *
     * Only a `finished` status reaches the amount check: the gateway's
     * price_amount, never actually_paid, never outcome_amount, see
     * getPaymentStatus()'s docblock on why those aren't the crediting figure
     *, must match the deposit's stored amount_usd. This is crypto's OWN
     * tamper guard; confirm()'s NGN one is gated on amount_ngn !== null and
     * deliberately does not run for this rail (see that guard's comment). A
     * mismatch is logged and stops short of crediting.
     *
     * Crediting itself goes through the same lock + re-check pattern as
     * creditOnce(): a second call for an already-completed deposit (a
     * webhook retry, a manual admin re-check) is a no-op, never a double
     * credit.
     */
    public function creditCrypto(string $providerPaymentId): ?Deposit
    {
        $deposit = Deposit::where('provider_payment_id', $providerPaymentId)->first();

        if (! $deposit) {
            Log::warning('NOWPayments credit for unknown provider_payment_id', [
                'provider_payment_id' => $providerPaymentId,
            ]);

            return null;
        }

        // Fast idempotent path, already credited, no external call needed.
        if ($deposit->status === DepositStatus::Completed) {
            return $deposit;
        }

        // Trust anchor: server-side re-verify. Done OUTSIDE any DB lock so a
        // slow HTTP call never blocks the deposits/users tables.
        $status = $this->nowPayments->getPaymentStatus($providerPaymentId);

        if ($status->paymentStatus === 'partially_paid') {
            $deposit->update([
                'status' => DepositStatus::PartiallyPaid,
                'meta' => array_merge($deposit->meta ?? [], ['nowpayments_status' => $status->paymentStatus]),
            ]);

            return $deposit;
        }

        if ($status->paymentStatus !== 'finished') {
            $mappedStatus = match ($status->paymentStatus) {
                'failed' => DepositStatus::Failed,
                'expired' => DepositStatus::Expired,
                'refunded' => DepositStatus::Refunded,
                default => $deposit->status,
            };

            $deposit->update([
                'status' => $mappedStatus,
                'meta' => array_merge($deposit->meta ?? [], ['nowpayments_status' => $status->paymentStatus]),
            ]);

            return $deposit;
        }

        // Crypto's own amount check, deliberately NOT confirm()'s NGN
        // guard, which is gated on amount_ngn !== null and does not apply to
        // this rail (see that guard's comment in confirm()). A tolerance
        // comparison, not round()-then-!==: two floats that are the same
        // amount to the cent can still disagree past the 2nd decimal
        // (e.g. 50.1 vs 50.10000000001), which round() masks but a bare
        // !== on unrounded floats would not, 0.005 is half a cent, so
        // anything within a cent of the stored amount passes.
        if (abs($status->priceAmount - (float) $deposit->amount_usd) > 0.005) {
            Log::warning('NOWPayments price_amount does not match deposit', [
                'deposit_id' => $deposit->id,
                'expected_usd' => (float) $deposit->amount_usd,
                'gateway_price_amount' => $status->priceAmount,
            ]);

            return $deposit;
        }

        return $this->creditCryptoOnce($deposit, $status->priceAmount);
    }

    /**
     * Atomically flip the deposit to completed and credit the wallet, with a
     * lock + re-check so two concurrent calls credit exactly once, the same
     * pattern as creditOnce() above, kept separate rather than shared since
     * creditOnce() is TransactPay-specific (its ledger description says so).
     */
    private function creditCryptoOnce(Deposit $deposit, float $priceAmount): Deposit
    {
        return DB::transaction(function () use ($deposit, $priceAmount) {
            $locked = Deposit::whereKey($deposit->id)->lockForUpdate()->first();

            if ($locked->status === DepositStatus::Completed) {
                return $locked; // another request won the race
            }

            $locked->update(['status' => DepositStatus::Completed]);

            $this->wallet->credit(
                user: $locked->user,
                amount: $priceAmount,
                type: TransactionType::Deposit,
                description: 'Wallet funding via crypto',
                reference: $locked,
            );

            return $locked;
        });
    }

    /**
     * TransactPay webhook payloads vary in shape (Card / Bank Transfer /
     * Reserved Account, plus `data` vs `Data` casing). Pull the order
     * reference from whichever path is present.
     *
     * @param  array<string, mixed>  $payload
     */
    private function extractReference(array $payload): ?string
    {
        $data = $payload['data'] ?? $payload['Data'] ?? $payload;

        return $data['order']['reference']
            ?? $data['reference']
            ?? $data['orderReference']
            ?? $payload['reference']
            ?? null;
    }
}
