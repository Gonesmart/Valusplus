<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for the entire /admin area. Single admin permission level per CLAUDE.md
 * decision 8, a user either is an admin or they aren't.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isAdmin() === true) {
            return $next($request);
        }

        // Guests are already sent to login by the `auth` middleware ahead of this;
        // handle it here too for safety.
        if ($request->user() === null) {
            return redirect()->guest(route('login'));
        }

        // A signed-in non-admin who browses to an admin URL is sent to their own
        // dashboard instead of a dead 403. Write verbs still hard-fail (403), so a
        // forged admin action never quietly "succeeds" into a redirect.
        if ($request->isMethod('GET')) {
            return redirect()->route('dashboard');
        }

        abort(403);
    }
}
