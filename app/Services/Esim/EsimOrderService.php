<?php

namespace App\Services\Esim;

use App\DataTransferObjects\Esim\EsimProfileData;
use App\Enums\EsimOrderStatus;
use App\Enums\TransactionType;
use App\Exceptions\EsimUnavailableException;
use App\Models\EsimOrder;
use App\Models\EsimPlan;
use App\Models\EsimProfile;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Owns the eSIM purchase → provision → auto-refund lifecycle, the eSIM analogue
 * of OrderService. Same money rules (CLAUDE.md / MASTER §39):
 *
 *  - All balance movement goes through WalletService (one ledger row each).
 *  - The wallet is debited and COMMITTED before any provider HTTP call; a DB
 *    row lock is never held across a network call.
 *  - If the provider call fails, the debit is refunded immediately, never left
 *    stranded.
 *  - The customer is ALWAYS made whole on failure; the business absorbs
 *    provider losses. provider_refunded records whether the provider gave us
 *    the cost back (drives real-loss accounting).
 *  - Idempotency anchor is our generated transaction_id, sent to the provider,
 *    so a retry/timeout never provisions or charges twice.
 */
class EsimOrderService
{
    public function __construct(
        private readonly WalletService $wallet,
        private readonly EsimProviderManager $providers,
    ) {}

    /**
     * Buy one eSIM of $plan for $user. Returns the order (Completed if the
     * provider allocated synchronously, Provisioning if allocation is async and
     * will finish via poll/webhook/reconcile).
     */
    public function purchase(User $user, EsimPlan $plan): EsimOrder
    {
        $this->assertPurchasable($plan);

        $driver = $this->providers->driver($plan->provider);
        $transactionId = $this->newTransactionId();

        $amountPaid = (float) $plan->customer_price;
        $providerCost = (float) $plan->provider_cost;

        // Optional pre-purchase check. Runs BEFORE any debit, so an unavailable
        // plan never charges the customer.
        $validation = $driver->validatePurchase($plan);
        if (! $validation->ok) {
            throw new EsimUnavailableException($validation->message ?? 'This eSIM plan is temporarily unavailable.');
        }

        // Debit first and let it commit before the provider is ever called.
        $debit = $this->wallet->debit(
            user: $user,
            amount: $amountPaid,
            type: TransactionType::Purchase,
            description: "eSIM purchase: {$plan->name}",
        );

        try {
            $result = $driver->purchase($plan, $transactionId);
        } catch (Throwable $e) {
            // Debited but never provisioned, reverse now. No order row exists
            // yet, so the refund references the debit transaction (the same
            // deliberate exception OrderService makes on a failed provider call).
            $this->wallet->refund(
                user: $user,
                amount: $amountPaid,
                description: "Refund: eSIM provisioning failed for {$plan->name}",
                reference: $debit,
            );

            report($e);
            throw new EsimUnavailableException('This eSIM plan is temporarily unavailable.', 0, $e);
        }

        $status = $result->status === EsimOrderStatus::Completed
            ? EsimOrderStatus::Completed
            : EsimOrderStatus::Provisioning;

        $order = EsimOrder::create([
            'user_id' => $user->id,
            'provider' => $plan->provider,
            'transaction_id' => $transactionId,
            'provider_order_ref' => $result->providerOrderRef,
            'esim_plan_id' => $plan->id,
            'amount_paid' => $amountPaid,
            'provider_cost' => $providerCost,
            'profit' => round($amountPaid - $providerCost, 4),
            'status' => $status,
            'completed_at' => $status === EsimOrderStatus::Completed ? now() : null,
        ]);

        // Retroactively link the purchase ledger row to the order it paid for.
        $debit->reference()->associate($order)->save();

        if ($status === EsimOrderStatus::Completed && $result->profile !== null) {
            $this->upsertProfile($order, $result->profile);
        }

        return $order;
    }

    /**
     * Poll the provider for a Provisioning order and advance it: Completed
     * (profile allocated) or Failed (terminal, auto-refund). A terminal order
     * is returned untouched.
     */
    public function checkOrderStatus(EsimOrder $order): EsimOrder
    {
        if ($order->status->isTerminal()) {
            return $order;
        }

        try {
            $result = $this->providers->driver($order->provider)->getOrderStatus($order->provider_order_ref);
        } catch (Throwable $e) {
            // A transient poll error must not touch money; leave the order
            // provisioning for the next reconcile pass.
            report($e);

            return $order;
        }

        return match ($result->status) {
            EsimOrderStatus::Completed => $this->markCompleted($order, $result->profile),
            EsimOrderStatus::Failed => $this->refundOrder(
                $order, EsimOrderStatus::Failed,
                $result->failureReason ?? 'Provisioning failed at the provider.',
                providerRefunded: false,
            ),
            default => $this->failIfTimedOut($order),
        };
    }

    /**
     * Mark a provisioned order Completed and persist its profile.
     */
    public function markCompleted(EsimOrder $order, ?EsimProfileData $profile): EsimOrder
    {
        if ($order->status === EsimOrderStatus::Completed) {
            if ($profile !== null) {
                $this->upsertProfile($order, $profile);
            }

            return $order;
        }

        $order->update(['status' => EsimOrderStatus::Completed, 'completed_at' => now()]);

        if ($profile !== null) {
            $this->upsertProfile($order, $profile);
        }

        return $order->refresh();
    }

    /**
     * The single auto-refund path (provisioning failure, cancellation). Locks
     * the order row so two callers can never double-refund; refund_processed is
     * only checked once the lock is held. The customer is refunded amount_paid
     * in full regardless of provider_refunded, which only changes whether this
     * order records a real loss (provider kept the cost) or nets to zero.
     */
    public function refundOrder(
        EsimOrder $order,
        EsimOrderStatus $terminalStatus,
        string $reason,
        bool $providerRefunded = false,
    ): EsimOrder {
        return DB::transaction(function () use ($order, $terminalStatus, $reason, $providerRefunded) {
            $locked = EsimOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->refund_processed) {
                return $locked;
            }

            $cost = (float) $locked->provider_cost;

            $locked->update([
                'status' => $terminalStatus,
                'refund_pending' => true,
                'provider_refunded' => $providerRefunded,
                'provider_refund_amount' => $providerRefunded ? $cost : null,
                'profit' => $providerRefunded ? 0 : round(-$cost, 4),
                'failure_reason' => $reason,
            ]);

            $this->wallet->refund(
                user: $locked->user,
                amount: (float) $locked->amount_paid,
                description: $reason,
                reference: $locked,
            );

            $locked->update(['refund_pending' => false, 'refund_processed' => true]);

            return $locked;
        });
    }

    /**
     * Customer/admin cancel of an unactivated eSIM: tell the provider first,
     * then always refund in full. providerRefunded reflects the observed
     * cancel result (a provider that cancelled unused stock returns our cost).
     */
    public function cancel(EsimOrder $order, string $reason): EsimOrder
    {
        if ($order->status->isTerminal()) {
            return $order;
        }

        $providerCancelled = $this->cancelAtProvider($order);

        return $this->refundOrder($order, EsimOrderStatus::Cancelled, $reason, providerRefunded: $providerCancelled);
    }

    /**
     * Top up an already-provisioned eSIM with more data. Same money flow as
     * purchase(): validate/charge, call the provider, refund on failure. On
     * success the existing profile's allowance/expiry are refreshed.
     */
    public function topUp(User $user, EsimProfile $profile, EsimPlan $plan): EsimOrder
    {
        $this->assertPurchasable($plan);

        $driver = $this->providers->driver($plan->provider);

        if (! $driver->supportsTopUp() || ! $plan->supports_topup) {
            throw new EsimUnavailableException('This eSIM cannot be topped up.');
        }

        $transactionId = $this->newTransactionId();
        $amountPaid = (float) $plan->customer_price;
        $providerCost = (float) $plan->provider_cost;

        $debit = $this->wallet->debit(
            user: $user,
            amount: $amountPaid,
            type: TransactionType::Purchase,
            description: "eSIM top-up: {$plan->name}",
        );

        try {
            $result = $driver->topUp($plan, (string) $profile->iccid, $transactionId);
        } catch (Throwable $e) {
            $this->wallet->refund(
                user: $user,
                amount: $amountPaid,
                description: "Refund: eSIM top-up failed for {$plan->name}",
                reference: $debit,
            );

            report($e);
            throw new EsimUnavailableException('This top-up is temporarily unavailable.', 0, $e);
        }

        $order = EsimOrder::create([
            'user_id' => $user->id,
            'provider' => $plan->provider,
            'transaction_id' => $transactionId,
            'provider_order_ref' => $result->providerOrderRef,
            'esim_plan_id' => $plan->id,
            'amount_paid' => $amountPaid,
            'provider_cost' => $providerCost,
            'profit' => round($amountPaid - $providerCost, 4),
            'status' => EsimOrderStatus::Completed,
            'is_topup' => true,
            'topup_iccid' => $profile->iccid,
            'completed_at' => now(),
        ]);

        $debit->reference()->associate($order)->save();

        if ($result->profile !== null) {
            $this->upsertProfile($profile->order, $result->profile, $profile);
        }

        return $order;
    }

    private function cancelAtProvider(EsimOrder $order): bool
    {
        try {
            $cancelled = $this->providers->driver($order->provider)->cancel((string) $order->provider_order_ref);
        } catch (Throwable $e) {
            report($e);
            $cancelled = false;
        }

        if (! $cancelled) {
            Log::warning('esim.provider_cancel_failed', [
                'order_id' => $order->id,
                'provider' => $order->provider,
            ]);
        }

        return $cancelled;
    }

    /**
     * A provisioning order that has outlived the configured timeout is treated
     * as a terminal failure and refunded (MASTER §39: don't leave money
     * suspended forever waiting on a stuck async allocation).
     */
    private function failIfTimedOut(EsimOrder $order): EsimOrder
    {
        $timeout = (int) config('esim.provisioning_timeout_minutes', 15);

        if ($order->created_at !== null && $order->created_at->addMinutes($timeout)->isPast()) {
            return $this->refundOrder(
                $order, EsimOrderStatus::Failed,
                'The eSIM did not provision in time and was refunded.',
                providerRefunded: false,
            );
        }

        return $order;
    }

    /**
     * Create or refresh the profile for a completed order. A top-up passes the
     * existing profile so its allowance/expiry are updated in place rather than
     * duplicated.
     */
    private function upsertProfile(EsimOrder $order, EsimProfileData $data, ?EsimProfile $existing = null): EsimProfile
    {
        $attributes = array_filter([
            'iccid' => $data->iccid,
            'imsi' => $data->imsi,
            'eid' => $data->eid,
            'activation_code' => $data->activationCode,
            'qr_code_url' => $data->qrCodeUrl,
            'smdp_address' => $data->smdpAddress,
            'apn' => $data->apn,
            'status' => $data->status,
            'data_amount_bytes' => $data->dataAmountBytes,
            'data_used_bytes' => $data->dataUsedBytes,
            'expires_at' => $data->expiresAt,
        ], fn ($v): bool => $v !== null);

        // Query directly rather than through $order->profile: reading that
        // relation would cache a null on the order instance (before this row
        // exists), and the caller returning $order would then see stale null.
        $profile = $existing
            ?? EsimProfile::query()->firstOrNew(['esim_order_id' => $order->id], [
                'user_id' => $order->user_id,
                'provider' => $order->provider,
            ]);

        $profile->fill($attributes);
        $profile->save();

        // Keep the in-memory order consistent for callers that read ->profile.
        $order->setRelation('profile', $profile);

        return $profile;
    }

    private function assertPurchasable(EsimPlan $plan): void
    {
        if (! $plan->is_active) {
            throw new EsimUnavailableException('This eSIM plan is not available.');
        }
    }

    private function newTransactionId(): string
    {
        return 'esim_'.Str::uuid()->toString();
    }
}
