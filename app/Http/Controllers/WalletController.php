<?php

namespace App\Http\Controllers;

use App\Enums\DepositStatus;
use App\Models\Deposit;
use App\Services\DepositService;
use App\Services\PricingCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class WalletController extends Controller
{
    public function __construct(
        private readonly DepositService $deposits,
        private readonly PricingCalculator $pricing,
    ) {}

    public function index(Request $request): View
    {
        return view('wallet.index', [
            // Shown so the user understands the NGN they'll pay for wallet credit.
            'rate' => $this->pricing->effectiveUsdNgnRate(),
        ]);
    }

    public function deposit(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'amount_ngn' => ['required', 'numeric', 'min:500', 'max:10000000'],
            // TransactPay's create-payment-link call requires a customer mobile.
            // A user who already has one on file isn't asked again, the form
            // omits the field entirely for them, so it's only required here
            // when there's nothing already on record.
            'phone' => $user->phone
                ? ['nullable', 'string', 'regex:/^[0-9+][0-9+\-\s]{6,19}$/']
                : ['required', 'string', 'regex:/^[0-9+][0-9+\-\s]{6,19}$/'],
        ]);

        if (! empty($validated['phone'])) {
            $user->update(['phone' => trim($validated['phone'])]);
        }

        try {
            $deposit = $this->deposits->initiateHostedCheckout($user, (float) $validated['amount_ngn']);
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'We could not start your payment. Please try again in a moment.');
        }

        // External domain, TransactPay's hosted checkout page, not ours.
        return redirect()->away($deposit->meta['redirect_url']);
    }

    /**
     * Bank-transfer instructions: shows the account to transfer into and polls
     * for confirmation. Crediting is driven by the webhook + verify.
     */
    public function transfer(Request $request, Deposit $deposit): View|RedirectResponse
    {
        abort_unless($deposit->user_id === $request->user()->id, 403);

        if ($deposit->status === DepositStatus::Completed) {
            return redirect()->route('wallet.index')->with('status', 'Your wallet has been credited. Thank you!');
        }

        return view('wallet.transfer', ['deposit' => $deposit]);
    }

    /**
     * Polled by the instructions page. Re-verifies with TransactPay (idempotent)
     * and reports the current status so the page can react the moment the
     * transfer lands, even if the webhook is delayed.
     */
    public function transferStatus(Request $request, Deposit $deposit): JsonResponse
    {
        abort_unless($deposit->user_id === $request->user()->id, 403);

        try {
            $this->deposits->confirm($deposit->gateway_reference);
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json(['status' => $deposit->fresh()->status->value]);
    }

    /**
     * TransactPay's post-payment redirect target, passed as RedirectUrl on
     * both the legacy order-create flow and initiateHostedCheckout()'s
     * createPaymentLink() call. Never credits on arrival, anyone can type
     * this URL, so confirm()'s server-side verify is what decides, not the
     * fact that someone landed here. confirm() is idempotent, so repeat
     * visits (a refresh, a double-click) never double-credit.
     */
    public function callback(Request $request): RedirectResponse
    {
        $reference = $request->query('reference') ?? $request->query('orderReference');

        if (! $reference) {
            return redirect()->route('wallet.index')
                ->with('status', 'If your payment succeeded, your wallet has been credited.');
        }

        // A reference with no matching deposit falls through to confirm(),
        // which logs it and returns null without crediting, nothing to
        // check ownership against, nothing sensitive to leak either way.
        $deposit = Deposit::where('gateway_reference', $reference)->first();
        abort_unless(! $deposit || $deposit->user_id === $request->user()->id, 403);

        // Status before we confirm, so we only fire the marketing PURCHASE event
        // on the transition to Completed, never again on a page refresh.
        $wasCompleted = $deposit?->status === DepositStatus::Completed;

        $confirmed = null;
        try {
            $confirmed = $this->deposits->confirm((string) $reference);
        } catch (Throwable $e) {
            report($e);
        }

        // Real money in: flash a one-off Snapchat PURCHASE for the pixel to fire
        // on the wallet page we redirect to (browser conversion, using the NGN
        // actually paid). Only on the just-completed transition, and only for
        // this rail's NGN deposits (amount_ngn present).
        if ($confirmed?->status === DepositStatus::Completed && ! $wasCompleted && $confirmed->amount_ngn !== null) {
            session()->flash('snapchat_track', 'PURCHASE');
            session()->flash('snapchat_price', (float) $confirmed->amount_ngn);
            session()->flash('snapchat_currency', 'NGN');
            session()->flash('snapchat_transaction_id', $confirmed->gateway_reference);
        }

        $message = $confirmed?->status === DepositStatus::Completed
            ? 'Your wallet has been credited. Thank you!'
            : 'Your payment is still being confirmed, we will credit your wallet automatically once it clears.';

        return redirect()->route('wallet.index')->with('status', $message);
    }
}
