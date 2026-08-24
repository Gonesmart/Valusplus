<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\TransactionType;
use App\Exceptions\NoProviderAvailableException;
use App\Exceptions\Providers\ProviderApiException;
use App\Models\CanonicalService;
use App\Models\Country;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\Setting;
use App\Models\User;
use App\Support\ProviderBalanceAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Owns the purchase → poll → auto-refund lifecycle for number orders.
 * All money movement goes through WalletService; this class only ever
 * decides *when* a refund is owed and guards against paying it twice.
 */
class OrderService
{
    public function __construct(
        private readonly WalletService $wallet,
        private readonly ProviderManager $providers,
        private readonly CanonicalCatalog $catalog,
        private readonly PricingCalculator $pricing,
    ) {}

    /**
     * Check balance → debit → call the provider → create the order.
     *
     * The debit commits (and is visible) BEFORE the provider is ever called
     *, per CLAUDE.md's money-flow rule, a slow external HTTP call must
     * never happen while a DB transaction/row lock is held open. If the
     * provider call then fails, the debit is reversed immediately rather
     * than left stranded for a background sweep to find.
     */
    public function purchaseNumber(User $user, Service $service, Country $country, array $options = []): Order
    {
        if ($service->provider !== $country->provider) {
            throw new InvalidArgumentException(
                "Service provider [{$service->provider}] does not match country provider [{$country->provider}].",
            );
        }

        $pricing = ServicePricing::query()
            ->where('service_id', $service->id)
            ->where('country_id', $country->id)
            ->firstOrFail();

        $cost = (float) $pricing->cost;
        $userPrice = (float) $pricing->user_price;

        $options = $this->withMaxPrice($service->provider, $cost, $options);

        $debit = $this->wallet->debit(
            user: $user,
            amount: $userPrice,
            type: TransactionType::Purchase,
            description: "Number purchase: {$service->name} ({$country->name})",
        );

        try {
            $purchased = $this->providers->driver($service->provider)->purchaseNumber(
                $country->provider_country_code,
                $service->provider_service_code,
                $options,
            );
        } catch (Throwable $e) {
            // Already debited, provider never fulfilled it, reverse now. No
            // Order exists yet at this point (the provider call is what would
            // have produced provider_order_id), so this refund's reference is
            // the debit Transaction rather than an Order, the one deliberate
            // exception to "refunds reference the Order" elsewhere in this
            // class. Distinguishable via reference_type in reconciliation
            // queries. No provider cost was ever paid here either (the
            // purchase itself failed), so there's no provider-loss to record.
            $this->wallet->refund(
                user: $user,
                amount: $userPrice,
                description: "Refund: provider purchase failed for {$service->name} ({$country->name}), {$e->getMessage()}",
                reference: $debit,
            );

            throw $e;
        }

        $order = Order::create([
            'user_id' => $user->id,
            'provider' => $service->provider,
            'provider_order_id' => $purchased->providerOrderId,
            'service_id' => $service->id,
            'country_id' => $country->id,
            'phone_number' => $purchased->phoneNumber,
            'cost' => $cost,
            'user_price' => $userPrice,
            'profit' => round($userPrice - $cost, 4),
            'status' => OrderStatus::Pending,
            'expires_at' => $purchased->expiresAt,
        ]);

        // Retroactively link the purchase ledger row to the order it paid
        // for, it didn't exist yet at debit time.
        $debit->reference()->associate($order)->save();

        return $order;
    }

    /**
     * Unified-catalogue purchase: charge one price, fulfil from the cheapest
     * IN-STOCK provider. This is the storefront's buy path.
     *
     * Protect-margin waterfall (the business rule the customer chose):
     *  - The price CHARGED is the cheapest offer's user_price, markup on the
     *    lowest cost, exactly what the storefront quoted. It never changes,
     *    whichever provider ends up fulfilling.
     *  - Eligible providers are only those whose cost still clears that charged
     *    price (cost <= user_price, so profit is never negative). The cheapest
     *    always qualifies; a pricier fallback only qualifies while it stays
     *    profitable. A too-expensive provider is skipped, never sold at a loss.
     *
     * Money flow mirrors purchaseNumber() exactly, one debit, committed BEFORE
     * any provider HTTP call, no DB lock held across a call. The ONE debit is
     * tried against each eligible provider cheapest-first; the first to return
     * a number wins and the Order records THAT provider and its own cost (so
     * profit reflects who actually fulfilled). If every eligible provider fails
     * or is out of stock, the single debit is refunded in full and
     * NoProviderAvailableException is thrown, so the customer is always made
     * whole and never left with a stranded debit.
     */
    public function purchaseCheapest(User $user, CanonicalService $canonical, string $countryName, array $options = []): Order
    {
        $offers = $this->catalog->offersFor($canonical, $countryName);

        if ($offers->isEmpty()) {
            throw new NoProviderAvailableException("No active provider offers {$canonical->name} for {$countryName}.");
        }

        // The quoted/charged price: markup on the cheapest cost. Fixed for the
        // whole waterfall, the customer is charged this no matter who fulfils.
        $charged = $offers->first()->userPrice;

        // Optional minimum profit floor (admin Setting, in NGN, default 0). A
        // provider may only fulfil if it still leaves at least this much profit,
        // so a pricier fallback provider never quietly erodes the margin below
        // the floor. cost <= charged (profit >= 0) is the floor=0 case; the
        // cheapest offer always clears any floor up to the markup itself. A tiny
        // epsilon absorbs float noise at the exact break-even boundary.
        $minProfit = $this->pricing->convertNgnToUsd((float) Setting::get('min_profit_ngn', 0));
        $eligible = $offers->filter(fn ($offer) => ($charged - $offer->cost) >= $minProfit - 0.00001)->values();

        // With the floor set above the markup, even the cheapest can't clear it:
        // fail cleanly BEFORE any debit rather than debiting then refunding.
        if ($eligible->isEmpty()) {
            throw new NoProviderAvailableException("No provider meets the minimum profit for {$canonical->name} ({$countryName}).");
        }

        // Debit ONCE, up front, and let it commit before any provider is called.
        $debit = $this->wallet->debit(
            user: $user,
            amount: $charged,
            type: TransactionType::Purchase,
            description: "Number purchase: {$canonical->name} ({$countryName})",
        );

        foreach ($eligible as $offer) {
            $service = Service::find($offer->serviceId);
            $country = Country::find($offer->countryId);

            if (! $service || ! $country) {
                continue;
            }

            try {
                $purchased = $this->providers->driver($offer->provider)->purchaseNumber(
                    $country->provider_country_code,
                    $service->provider_service_code,
                    $this->withMaxPrice($offer->provider, $offer->cost, $options),
                );
            } catch (Throwable $e) {
                // Out of stock / provider error, fall through to the next
                // eligible provider. Logged (real name), never surfaced.
                report($e);
                Log::warning('order.waterfall_attempt_failed', [
                    'provider' => $offer->provider,
                    'service_id' => $offer->serviceId,
                    'country_id' => $offer->countryId,
                    'message' => $e->getMessage(),
                ]);

                // Out-of-funds detection: a known sentinel (Daisy/Hero speak the
                // SMS-Activate dialect) OR the message text, Get A Text throws a
                // plain RuntimeException on low balance with no sentinel, so we
                // also match its wording.
                $noFunds = ($e instanceof ProviderApiException && in_array($e->sentinel, ['NO_MONEY', 'NO_BALANCE'], true))
                    || (bool) preg_match('/no money|no funds|insufficient|not enough|balance too low|low balance|top ?up/i', $e->getMessage());

                // Admin-visible reason (Provider Performance page), so "why did
                // this fail" is answerable without SSH. Sentinel when we have a
                // known code, NO_MONEY for a detected funds problem, else generic.
                \App\Support\ProviderFailureLog::record(
                    provider: $offer->provider,
                    sentinel: $e instanceof ProviderApiException ? $e->sentinel : ($noFunds ? 'NO_MONEY' : 'ERROR'),
                    message: $e->getMessage(),
                    service: $service->name ?? $canonical->name,
                    country: $country->name ?? $countryName,
                );

                // Flag the provider out of funds so it is EXCLUDED from the next
                // quote/rental (CanonicalCatalog), which reroutes new orders to a
                // funded provider instead of this one poisoning the quote. The
                // flag clears on the next successful sale or a positive balance
                // check (admin Readiness page / providers:check).
                if ($noFunds) {
                    ProviderBalanceAlert::flagEmpty($offer->provider);
                }

                continue;
            }

            // A sale went through: this provider clearly has funds again.
            ProviderBalanceAlert::clear($offer->provider);

            $order = Order::create([
                'user_id' => $user->id,
                'provider' => $offer->provider,
                'provider_order_id' => $purchased->providerOrderId,
                'service_id' => $service->id,
                'country_id' => $country->id,
                'phone_number' => $purchased->phoneNumber,
                'cost' => $offer->cost,
                // Charged stays the quoted price; profit is against the
                // fulfilling provider's own cost (>= 0 by the eligibility rule).
                'user_price' => $charged,
                'profit' => round($charged - $offer->cost, 4),
                'status' => OrderStatus::Pending,
                'expires_at' => $purchased->expiresAt,
            ]);

            $debit->reference()->associate($order)->save();

            return $order;
        }

        // Every eligible provider failed or was out of stock: reverse the one
        // debit and signal unavailability. The debit's reference stays the
        // Transaction (no Order was ever created), the same deliberate
        // exception purchaseNumber() makes on a failed provider call.
        $this->wallet->refund(
            user: $user,
            amount: $charged,
            description: "Refund: no provider available for {$canonical->name} ({$countryName}).",
            reference: $debit,
        );

        throw new NoProviderAvailableException("All eligible providers failed for {$canonical->name} ({$countryName}).");
    }

    /**
     * Injects the max_price ceiling that surge-pricing providers (Daisy/Hero,
     * config flag requires_max_price) demand on every rent call, keyed off the
     * config flag, not the provider class, so SMSPool/Get A Text's call shape
     * is untouched. Buffer is admin-settable (provider_max_price_buffer_percent)
     * since a ceiling equal to our synced cost would fail on any normal price
     * drift, not just a real surge. A caller-supplied max_price always wins.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function withMaxPrice(string $provider, float $cost, array $options): array
    {
        if (config("providers.{$provider}.requires_max_price") && ! isset($options['max_price'])) {
            $buffer = (float) Setting::get('provider_max_price_buffer_percent', '25');
            $options['max_price'] = round($cost * (1 + $buffer / 100), 4);
        }

        return $options;
    }

    /**
     * Poll the provider for this order's current status. Fills in the code
     * on completion; routes to the single auto-refund path on a
     * provider-side refund, cancellation, or expiry with no code received.
     *
     * $providerRefunded on each refundOrder() call reflects what we actually
     * know from the provider's response, only SMSPool's status 6 ("This
     * order has been refunded") explicitly confirms the provider gave us the
     * cost back. Cancellation and expiry carry no such confirmation in the
     * response shapes we have on file, so they default to false (we ate the
     * cost) rather than assuming recovery.
     */
    public function checkOrderStatus(Order $order): Order
    {
        if ($this->isTerminal($order->status)) {
            return $order;
        }

        $result = $this->providers->driver($order->provider)->checkStatus($order->provider_order_id);

        return match ($result->status) {
            OrderStatus::Completed => tap($order)->update([
                'status' => OrderStatus::Completed,
                'code' => $result->code,
                'full_code' => $result->fullCode,
            ]),
            OrderStatus::Refunded => $this->refundOrder(
                $order, OrderStatus::Refunded, 'Provider refunded this order.', providerRefunded: true,
            ),
            OrderStatus::Cancelled => $this->refundOrder(
                $order, OrderStatus::Cancelled, 'Order was cancelled.', providerRefunded: false,
            ),
            default => $this->handleStillPending($order),
        };
    }

    /**
     * The single auto-refund path for every trigger (expiry, provider
     * refund, cancellation). Locks the order row so two concurrent callers
     * (e.g. a poll job and a manual admin retry) can never double-refund, * `refund_processed` is checked only after the lock is held.
     *
     * The user is always refunded their user_price in full regardless of
     * $providerRefunded, the business absorbs provider losses, the user never
     * does. Profit is ZERO on any refunded rental: profit is only ever
     * realised on completed sales (see AdminMetrics::profitUsd), so a refunded
     * order contributes nothing either way. We deliberately no longer record a
     * negative "cost eaten" here, the site cannot reliably know whether a
     * provider actually refunded us on an expiry, so guessing a loss produced
     * misleading P&L. `provider_refunded` / `provider_refund_amount` are still
     * recorded for the audit trail, they just no longer drive any profit
     * figure.
     */
    public function refundOrder(
        Order $order,
        OrderStatus $terminalStatus,
        string $reason,
        bool $providerRefunded = false,
    ): Order {
        return DB::transaction(function () use ($order, $terminalStatus, $reason, $providerRefunded) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->refund_processed) {
                return $locked;
            }

            $cost = (float) $locked->cost;

            $locked->update([
                'status' => $terminalStatus,
                'refund_pending' => true,
                'provider_refunded' => $providerRefunded,
                'provider_refund_amount' => $providerRefunded ? $cost : null,
                // A refunded rental keeps no profit and records no loss.
                'profit' => 0,
                // Written once, here, only on the Cancelled transition, see
                // the migration's comment for why this must never be
                // conflated with updated_at.
                'cancelled_at' => $terminalStatus === OrderStatus::Cancelled ? now() : $locked->cancelled_at,
            ]);

            $this->wallet->refund(
                user: $locked->user,
                amount: (float) $locked->user_price,
                description: $reason,
                reference: $locked,
            );

            $locked->update(['refund_pending' => false, 'refund_processed' => true]);

            return $locked;
        });
    }

    /**
     * Cancels a still-active order: tells the provider first, then always
     * refunds the customer in full, win or lose at the provider. Used by
     * both the customer self-cancel and admin-cancel paths, $isAdmin only
     * changes what gets logged if the provider call fails, never the refund
     * outcome.
     */
    public function cancelOrder(Order $order, string $reason, bool $isAdmin = false, bool $byCustomer = false): Order
    {
        if ($this->isTerminal($order->status)) {
            return $order;
        }

        // Record that the customer pressed "Cancel this order" (vs an admin or
        // system cancel), before the terminal refund locks/updates the row.
        if ($byCustomer) {
            $order->update(['user_cancelled' => true]);
        }

        $providerCancelled = $this->cancelAtProvider($order, $isAdmin);

        // providerRefunded now reflects the observed cancel result, not a
        // hardcoded false. Direct evidence for Hero: its dashboard shows
        // cancelled orders refunded, 8 cancelled orders, only $0.165
        // actually spent, matching the 3 orders that actually completed. A
        // successful provider cancel means they took the number back, so
        // profit should net to 0, not record a loss that never happened.
        return $this->refundOrder($order, OrderStatus::Cancelled, $reason, providerRefunded: $providerCancelled);
    }

    /**
     * Calls the provider's cancelOrder() OUTSIDE any DB lock (per the
     * money-flow rule: never hold a row lock across an external HTTP call)
     * and records only whether that call itself succeeded on
     * `provider_cancelled`. A failed call (exception or a false return) is
     * logged but never thrown, the caller must still proceed to refund the
     * customer regardless of what the provider did.
     *
     * provider_cancelled records only that the cancel request was
     * acknowledged, it is NOT, by itself, a statement that the provider
     * refunded us. Whether callers may treat a successful cancel as a
     * refund is a per-caller, evidence-based decision, not something this
     * method decides: cancelOrder() has direct evidence for Hero (a
     * successful cancel does return the cost) and passes this return value
     * through as providerRefunded; handleStillPending()'s expiry path has
     * no such evidence and deliberately keeps providerRefunded hardcoded
     * false regardless of what this method returns. See each caller's own
     * comment.
     */
    private function cancelAtProvider(Order $order, bool $isAdmin = false): bool
    {
        try {
            $providerCancelled = $this->providers->driver($order->provider)->cancelOrder($order->provider_order_id);
        } catch (Throwable $e) {
            report($e);
            $providerCancelled = false;
        }

        if (! $providerCancelled) {
            Log::warning('order.provider_cancel_failed', [
                'order_id' => $order->id,
                'provider' => $order->provider,
                'is_admin' => $isAdmin,
            ]);
        }

        $order->update(['provider_cancelled' => $providerCancelled]);

        return $providerCancelled;
    }

    private function handleStillPending(Order $order): Order
    {
        if ($order->expires_at !== null && $order->expires_at->isPast()) {
            $this->cancelAtProvider($order);

            // Deliberately still hardcoded false here, unlike cancelOrder()
            // above, we have direct evidence a successful CANCEL returns
            // the cost (Hero's dashboard), but none at all about EXPIRY;
            // no provider API documents what happens to the reserved cost
            // when a number simply times out unclaimed. Same discipline
            // that produced provider_cancelled in the first place: record
            // what's observed, infer nothing. Do not extend this to
            // providerRefunded: true without direct evidence for expiry
            // specifically, a successful cancelAtProvider() call here only
            // confirms the provider acknowledged the cancel, not that the
            // reserved cost was returned.
            return $this->refundOrder(
                $order, OrderStatus::Expired, 'No code arrived before the number expired.', providerRefunded: false,
            );
        }

        return $order;
    }

    private function isTerminal(OrderStatus $status): bool
    {
        return in_array($status, [
            OrderStatus::Completed,
            OrderStatus::Cancelled,
            OrderStatus::Expired,
            OrderStatus::Refunded,
        ], true);
    }
}
