<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for the entire crypto-deposit flow (wallet/crypto/*). The flow
 * creates real NOWPayments deposit addresses and credits via the IPN path
 * (NowPaymentsWebhookController -> DepositService::creditCrypto), with the
 * admin manual Verify as the recovery path if an IPN is ever missed. This
 * gate stays so the whole rail can be switched off per environment (e.g.
 * before the NOWPayments webhook + IPN secret are registered). Every route
 * behind this middleware 404s while config('services.nowpayments.
 * crypto_deposits_enabled') is false, so the flow is unreachable rather
 * than reachable-but-broken.
 */
class EnsureCryptoDepositsAreEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('services.nowpayments.crypto_deposits_enabled') === true, 404);

        return $next($request);
    }
}
