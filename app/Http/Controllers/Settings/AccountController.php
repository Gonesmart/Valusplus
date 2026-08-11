<?php

namespace App\Http\Controllers\Settings;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Self-service account deletion (on request). Password-confirmed. To keep the
 * financial ledger sound (orders/deposits/transactions must not be orphaned),
 * deletion de-identifies the account and disables login rather than dropping
 * the row: personal details are scrubbed, the password is randomised, and the
 * account is banned, so the user is effectively gone and their data removed,
 * while anonymised accounting records remain.
 */
class AccountController extends Controller
{
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        // Admins can't self-delete here (avoid locking out the panel); do it
        // from another admin account or via the DB.
        if ($user->isAdmin()) {
            return back()->with('error', 'Admin accounts cannot be deleted from here.');
        }

        // Protect the customer's money: make them empty the wallet first.
        if ((float) $user->balance > 0) {
            return back()->with('error', 'Please spend or withdraw your wallet balance before deleting your account.');
        }

        $user->forceFill([
            'name' => 'Deleted account',
            'email' => 'deleted_'.$user->id.'@deleted.'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'valusplus.online'),
            'email_verified_at' => null,
            'password' => Hash::make(Str::random(48)),
            'status' => UserStatus::Banned,
        ])->save();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('status', 'Your account has been deleted. We\'re sorry to see you go.');
    }
}
