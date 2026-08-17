<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for the manual bank-transfer deposit flow (wallet/manual/*). The rail
 * shows the admin-set account and takes a receipt upload; an admin approves
 * before crediting. Admin-toggleable via the `manual_deposit_enabled` Setting
 * so it can be switched off (e.g. while no bank account is configured). Every
 * route behind this middleware 404s while it's off, unreachable rather than
 * reachable-but-broken, mirroring EnsureCryptoDepositsAreEnabled.
 */
class EnsureManualDepositsAreEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) (int) Setting::get('manual_deposit_enabled', 0), 404);

        return $next($request);
    }
}
