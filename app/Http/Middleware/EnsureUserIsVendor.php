<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for the entire /vendor area. Access requires an approved, active vendor
 * record (MASTER §3) AND the marketplace feature being on. Vendor authorization
 * is per-user; scoping to the vendor's OWN data is enforced in each controller
 * (a vendor must never reach another vendor's products/orders/credentials).
 */
class EnsureUserIsVendor
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('marketplace.feature_enabled'), 404);
        abort_unless($request->user()?->isVendor() === true, 403);

        return $next($request);
    }
}
