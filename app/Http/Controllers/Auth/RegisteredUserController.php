<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\TikTokEvents;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function create(\Illuminate\Http\Request $request): View
    {
        $this->stashBuyIntent($request);

        return view('auth.register');
    }

    /** Same page inside the ad funnel: minimal chrome, funnel-internal links. */
    public function createFunnel(\Illuminate\Http\Request $request): View
    {
        $this->stashBuyIntent($request);

        return view('auth.register', ['funnel' => true]);
    }

    /**
     * Carry a "buy this" intent from the public pricing widgets through signup:
     * the storefront pre-selects this country + service on the first dashboard
     * load so the visitor doesn't repeat the pick.
     */
    private function stashBuyIntent(\Illuminate\Http\Request $request): void
    {
        if ($request->filled('ic')) {
            session(['buy_intent' => [
                'country' => (string) $request->query('ic'),
                'service' => (string) $request->query('is', ''),
            ]]);
        }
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

        // Track the "CompleteRegistration" conversion TWO ways for reliability,
        // both stamped with the SAME event_id so TikTok deduplicates them:
        //   1. Browser pixel: flashed here, fired by partials/tiktok-pixel on the
        //      dashboard the user lands on (works when JS runs).
        //   2. Events API: sent server-side below (works even if the pixel is
        //      blocked). Runs after the response so signup is never slowed.
        $eventId = (string) Str::uuid();
        session()->flash('tiktok_track', 'CompleteRegistration');
        session()->flash('tiktok_event_id', $eventId);

        $context = [
            'email' => $user->email,
            'external_id' => (string) $user->id,
            'ip' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
            'url' => $request->fullUrl(),
        ];

        dispatch(function () use ($eventId, $context) {
            app(TikTokEvents::class)->track('CompleteRegistration', $eventId, $context);
        })->afterResponse();

        return redirect()->route('dashboard');
    }
}
