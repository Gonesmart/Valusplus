<?php

namespace App\Http\Controllers;

use App\Models\Deposit;
use App\Services\DepositService;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

/**
 * "Pay with crypto", the NOWPayments deposit flow. Gated by
 * EnsureCryptoDepositsAreEnabled (config('services.nowpayments.
 * crypto_deposits_enabled')) so the rail can be switched off per
 * environment. Crediting happens out-of-band via the IPN webhook
 * (NowPaymentsWebhookController -> DepositService::creditCrypto). The
 * gateway is never named to the customer anywhere in this flow, views,
 * titles, or error messages.
 */
class CryptoDepositController extends Controller
{
    /**
     * The shown-to-the-gateway retry message when NOWPayments can't be
     * reached, never a stack trace, never a fallback figure. Shared
     * between the GET (floor preview) and POST (submit) paths so the two
     * moments a RuntimeException can surface say the same thing.
     */
    private const GATEWAY_UNAVAILABLE_MESSAGE = "We couldn't check the minimum for that coin just now, please try again in a moment.";

    public function __construct(private readonly DepositService $deposits) {}

    /**
     * @return array{label: string, network: string}
     */
    private function offeredCoinOrAbort(string $ticker): array
    {
        $coins = config('services.nowpayments.offered_currencies');

        abort_unless(array_key_exists($ticker, $coins), 404);

        return $coins[$ticker];
    }

    /**
     * Step 1: pick a coin. Renders straight from config('services.
     * nowpayments.offered_currencies'), no API call, so this page can never
     * be slow or empty because of the flaky /v1/currencies endpoint.
     */
    public function pickCoin(): View
    {
        return view('wallet.crypto.pick', [
            'coins' => config('services.nowpayments.offered_currencies'),
        ]);
    }

    /**
     * Validated against the config keys themselves (Rule::in), not just a
     * shape-checking regex, an unrecognized ticker never reaches step 2 or
     * the API, it redirects back with a validation error instead.
     */
    public function selectCoin(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'currency' => ['required', 'string', Rule::in(array_keys(config('services.nowpayments.offered_currencies')))],
        ]);

        return redirect()->route('wallet.crypto.amount', ['currency' => $validated['currency']]);
    }

    /**
     * Step 2: amount entry. The floor shown is read live via
     * DepositService::effectiveMinimumDepositUsd(), never re-derived from
     * config or a direct minimumPaymentAmount() call, so the page always
     * reflects the one definition of the floor. A RuntimeException here
     * (gateway unreachable) replaces the floor hint with a retry message;
     * the form still renders so re-submitting retries the lookup.
     */
    public function amount(Request $request, string $currency): View
    {
        $coin = $this->offeredCoinOrAbort($currency);

        $floor = null;
        $floorError = null;

        try {
            $floor = $this->deposits->effectiveMinimumDepositUsd($currency);
        } catch (RuntimeException $e) {
            report($e);

            $floorError = self::GATEWAY_UNAVAILABLE_MESSAGE;
        }

        return view('wallet.crypto.amount', [
            'ticker' => $currency,
            'coin' => $coin,
            'floor' => $floor,
            'floorError' => $floorError,
        ]);
    }

    /**
     * DepositService::initiateCrypto() does its own floor resolution
     * (business-floor pre-check, then the live resolver), so this just
     * calls it and separates its two distinct failure modes:
     * InvalidArgumentException (amount below the floor, its message
     * already names the figure, shown verbatim) vs RuntimeException (the
     * gateway couldn't be reached, a generic retry message, never the raw
     * exception). Either way the form does not proceed to step 3.
     */
    public function storeAmount(Request $request, string $currency): RedirectResponse
    {
        $this->offeredCoinOrAbort($currency);

        $validated = $request->validate([
            'amount_usd' => ['required', 'numeric', 'gt:0'],
        ]);

        try {
            $deposit = $this->deposits->initiateCrypto($request->user(), (float) $validated['amount_usd'], $currency);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (RuntimeException $e) {
            report($e);

            return back()->withInput()->with('error', self::GATEWAY_UNAVAILABLE_MESSAGE);
        }

        return redirect()->route('wallet.crypto.pay', $deposit);
    }

    /**
     * Step 3: instructions. Crediting happens out-of-band via the IPN
     * webhook once the customer sends funds, so this page does not poll: the
     * credit lands in the wallet and history whether or not this page is
     * still open. The countdown is a plain client-side tick against
     * expiration_estimate_date, no fetch.
     */
    public function pay(Request $request, Deposit $deposit): View
    {
        abort_unless($deposit->user_id === $request->user()->id, 403);
        abort_unless($deposit->gateway === 'nowpayments', 404);

        $coin = config('services.nowpayments.offered_currencies')[$deposit->pay_currency] ?? null;

        return view('wallet.crypto.pay', [
            'deposit' => $deposit,
            'network' => $coin['network'] ?? $deposit->pay_currency,
            'qrSvg' => QrCode::svg($deposit->pay_address),
        ]);
    }
}
