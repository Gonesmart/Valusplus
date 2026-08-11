<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * App-level maintenance mode, toggled from the admin Settings page (the
 * `maintenance_mode` Setting) rather than `artisan down`, so it works on shared
 * hosting without a console and can be flipped from the dashboard.
 *
 * While ON, customers/visitors get the branded 503 maintenance page, but the
 * following ALWAYS pass through so the site stays operable and recoverable:
 *  - any authenticated admin (so they can browse and toggle it back off),
 *  - the auth routes (so a logged-out admin can log in to toggle it off),
 *  - the admin panel itself,
 *  - gateway webhooks (payments must still settle) and the health check.
 */
class CheckMaintenanceMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isEnabled()) {
            return $next($request);
        }

        if ($this->shouldBypass($request)) {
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

    private function shouldBypass(Request $request): bool
    {
        // Admins pass everywhere so they can manage the site and flip the toggle.
        if ($request->user()?->isAdmin()) {
            return true;
        }

        return $request->is(
            'admin',
            'admin/*',
            'login',
            'logout',
            'forgot-password',
            'reset-password',
            'reset-password/*',
            'webhooks/*',
            'up',
        );
    }
}
