<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Account deletion is request-and-approve. A customer submits a
 * password-confirmed request; the account stays fully usable until an admin
 * reviews it and performs the deletion (User::anonymizeAndBan via the admin
 * panel). The customer can cancel their own pending request at any time.
 */
class AccountController extends Controller
{
    public function requestDeletion(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        // Admins can't request self-deletion here (avoid locking out the panel).
        if ($user->isAdmin()) {
            return back()->with('error', 'Admin accounts cannot be deleted from here.');
        }

        if (! $user->hasRequestedDeletion()) {
            $user->forceFill(['deletion_requested_at' => now()])->save();
        }

        return back()->with('status', 'Your account deletion request has been submitted. An admin will review it shortly. You can keep using your account until then, or cancel the request.');
    }

    public function cancelDeletion(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasRequestedDeletion()) {
            $user->forceFill(['deletion_requested_at' => null])->save();
        }

        return back()->with('status', 'Your account deletion request has been cancelled.');
    }
}
