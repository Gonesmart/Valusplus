<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Fan a Mailable out to every admin. Best-effort: a mail failure (SMTP down,
 * misconfig) is logged, never thrown, so it can't break the customer/vendor
 * action that triggered it (e.g. submitting a vendor application). The in-app
 * bell feed (App\Support\Notifications) is the always-on channel; email is the
 * extra nudge.
 */
class AdminNotifier
{
    public static function mail(Mailable $mailable): void
    {
        $recipients = User::where('role', UserRole::Admin)
            ->whereNotNull('email')
            ->pluck('email')
            ->all();

        if ($recipients === []) {
            return;
        }

        // Send AFTER the HTTP response so SMTP latency never blocks the action
        // that triggered it. Shared hosting has no queue worker, so afterResponse
        // (runs in the same process during terminate) is the right tool here, not
        // ShouldQueue.
        dispatch(function () use ($recipients, $mailable) {
            try {
                Mail::to($recipients)->send($mailable);
            } catch (Throwable $e) {
                Log::warning('Admin notification email failed', ['message' => $e->getMessage()]);
            }
        })->afterResponse();
    }
}
