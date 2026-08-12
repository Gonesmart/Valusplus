<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $user = User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => Hash::make($request->validated('password')),
        ]);

        event(new Registered($user));

        // Frictionless signup: log the user straight in and drop them into the
        // app. No email-verification link/step (User is not MustVerifyEmail), and
        // nothing here blocks on an email being sent.
        Auth::login($user);

        // Fire the TikTok "CompleteRegistration" event on the page they land on
        // (the pixel partial reads this flash and calls ttq.track). Only does
        // anything when a Pixel ID is configured.
        session()->flash('tiktok_track', 'CompleteRegistration');

        return redirect()->route('dashboard');
    }
}
