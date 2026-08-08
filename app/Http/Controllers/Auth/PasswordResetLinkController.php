<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PasswordEmailRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * The message shown regardless of whether the submitted email has an
     * account — never branch this on the broker's return status, or the
     * response body itself becomes an account-enumeration oracle.
     */
    private const GENERIC_STATUS = 'If an account exists for that email address, a password reset link has been sent.';

    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Known limitation (accepted, not engineered around): response TIMING
     * still differs between a known and unknown email, because
     * sendResetLink() only does a synchronous mail send (SMTP round-trip)
     * when a user actually exists — an unknown address is a fast no-op.
     * That timing side-channel is out of scope for this work; do not add
     * artificial delays/queuing here to mask it.
     */
    public function store(PasswordEmailRequest $request): RedirectResponse
    {
        $request->ensureIsNotRateLimited();
        $request->hitRateLimiters();

        // Deliberately discard the broker's return value (RESET_LINK_SENT
        // vs INVALID_USER) — the HTTP response back to the browser must be
        // identical either way. Note this also swallows RESET_THROTTLED:
        // config/auth.php's passwords.users.throttle (60s) means the broker
        // itself silently sends nothing if the same email requests again
        // within a minute of its last token — that's separate from, and
        // faster than, our own 5/hour-per-email limiter below.
        Password::broker()->sendResetLink($request->only('email'));

        return back()->with('status', self::GENERIC_STATUS);
    }
}
