<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Lets any authenticated user (customer or admin) change their own password
 * from inside their dashboard. The current password is required and verified,
 * so a hijacked session can't silently rotate it. The page renders in whichever
 * shell the user belongs to, admins get the admin layout, customers the
 * dashboard layout.
 */
class PasswordController extends Controller
{
    public function edit(Request $request): View
    {
        return view('settings.password', [
            'layout' => $request->user()->isAdmin() ? 'layouts.admin' : 'layouts.dashboard',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = $request->user();
        $user->password = $validated['password']; // 'hashed' cast hashes on save
        $user->save();

        // Keep this session valid after the credential change.
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()
            ->route('account.password.edit')
            ->with('status', 'Password updated.');
    }
}
