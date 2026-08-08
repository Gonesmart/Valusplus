<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for the entire crypto-deposit flow (wallet/crypto/*). The flow
 * creates real NOWPayments deposit addresses, but nothing credits until the
 * increment-4 IPN path exists — a customer sending funds now would have
 * them land unattributed with no automated recovery. Every route behind
 * this middleware 404s while config('services.nowpayments.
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
