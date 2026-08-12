<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * App-level maintenance mode, toggled from the admin Settings page (the
 * `maintenance_mode` Setting) rather than `artisan down`, so it works on shared
 * hosting without a console and can be flipped from the dashboard.
 *
 * While ON, EVERY page shows the branded 503 maintenance page, including login,
 * so the public sees a full wall. Only these get through:
 *  - any already-authenticated admin (so they can browse and toggle it off),
 *  - gateway webhooks (payments must still settle) and the health check,
 *  - the auth + admin routes, but ONLY for someone holding the secret unlock
 *    link (Admin > Settings). Visiting `/login?unlock=<token>` drops a short
 *    cookie so a logged-out admin can reach login and turn it back off, while
 *    the public still hits the wall at `/login`.
 */
class CheckMaintenanceMode
{
    /** Routes an unlocked admin may reach to log in and flip the toggle. */
    private const RECOVERY_ROUTES = [
        'login', 'logout', 'forgot-password', 'reset-password', 'reset-password/*',
        'admin', 'admin/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isEnabled()) {
            return $next($request);
        }

        // Already-signed-in admins pass everywhere.
        if ($request->user()?->isAdmin()) {
            return $next($request);
        }

        // Server-to-server webhooks and the health check must never be walled.
        if ($request->is('webhooks/*', 'up')) {
            return $next($request);
        }

        $token = $this->bypassToken();

        // A valid ?unlock=<token> drops a short-lived cookie and reloads without
        // the query, so the admin can then reach login. Everyone else is walled.
        if ($token !== '' && hash_equals($token, (string) $request->query('unlock', ''))) {
            return redirect($request->url())->withCookie(Cookie::make('maint_bypass', $token, 60));
        }

        $unlocked = $token !== '' && hash_equals($token, (string) $request->cookie('maint_bypass', ''));

        if ($unlocked && $request->is(...self::RECOVERY_ROUTES)) {
            return $next($request);
        }

        return response()->view('errors.maintenance', [], 503)
            ->header('Retry-After', '3600');
    }

    private function isEnabled(): bool
    {
        try {
            return (bool) (int) Setting::get('maintenance_mode', 0);
        } catch (\Throwable) {
            // Settings table not ready (e.g. mid-migration): never lock the site.
            return false;
        }
    }

    /** The secret unlock token, generated on first use. Empty if DB unavailable. */
    private function bypassToken(): string
    {
        try {
            $token = (string) Setting::get('maintenance_bypass_token', '');
            if ($token === '') {
                $token = Str::random(40);
                Setting::set('maintenance_bypass_token', $token);
            }

            return $token;
        } catch (\Throwable) {
            return '';
        }
    }
}
