<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordEmailRequest extends FormRequest
{
    /**
     * Explicit limits (approved 2026-08-04): 5 requests/hour per submitted
     * email address, 10 requests/hour per IP. Both windows are 1 hour.
     */
    private const MAX_ATTEMPTS_PER_EMAIL = 5;

    private const MAX_ATTEMPTS_PER_IP = 10;

    private const DECAY_SECONDS = 3600;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // No 'exists:users' rule — validating existence here would turn
            // a 422 into an account-enumeration oracle before the request
            // even reaches the controller.
            'email' => ['required', 'string', 'email'],
        ];
    }

    public function ensureIsNotRateLimited(): void
    {
        if (RateLimiter::tooManyAttempts($this->emailThrottleKey(), self::MAX_ATTEMPTS_PER_EMAIL)
            || RateLimiter::tooManyAttempts($this->ipThrottleKey(), self::MAX_ATTEMPTS_PER_IP)) {
            throw ValidationException::withMessages([
                // Wording is identical no matter which limiter tripped, and
                // identical to the always-generic success message — the
                // rate-limit response itself must not be an oracle either.
                'email' => 'Too many password reset requests. Please try again later.',
            ]);
        }
    }

    public function hitRateLimiters(): void
    {
        RateLimiter::hit($this->emailThrottleKey(), self::DECAY_SECONDS);
        RateLimiter::hit($this->ipThrottleKey(), self::DECAY_SECONDS);
    }

    /**
     * Keyed on the raw submitted address, not on a resolved User — this
     * limiter must engage identically for an unknown email as for a real
     * one, or ITS behavior would leak account existence even though the
     * HTTP response body/redirect stays generic.
     */
    public function emailThrottleKey(): string
    {
        return 'password-email:'.Str::transliterate(Str::lower($this->input('email')));
    }

    public function ipThrottleKey(): string
    {
        return 'password-email-ip:'.$this->ip();
    }
}
