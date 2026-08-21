<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): View
    {
        $this->stashBuyIntent($request);

        return view('auth.login');
    }

    /** Same page inside the ad funnel: minimal chrome, funnel-internal links. */
    public function createFunnel(Request $request): View
    {
        $this->stashBuyIntent($request);

        return view('auth.login', ['funnel' => true]);
    }

    /**
     * Same "buy this" intent the register page captures, so a visitor who
     * already has an account and logs in from a pricing card lands on the
     * storefront with that country + service pre-selected.
     */
    private function stashBuyIntent(Request $request): void
    {
        if ($request->filled('ic')) {
            session(['buy_intent' => [
                'country' => (string) $request->query('ic'),
                'service' => (string) $request->query('is', ''),
            ]]);
        }
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
