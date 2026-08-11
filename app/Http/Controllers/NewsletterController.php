<?php

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class NewsletterController extends Controller
{
    /**
     * Store a newsletter signup. Idempotent on email so re-submitting the same
     * address never errors or creates a duplicate. Uses a named error bag
     * ('newsletter') so a validation error never bleeds into other forms that
     * also have an "email" field (e.g. the login form in the same footer/page).
     */
    public function store(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'max:255'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator, 'newsletter')->with('newsletter_scroll', true);
        }

        $email = strtolower(trim($request->input('email')));

        NewsletterSubscriber::firstOrCreate(
            ['email' => $email],
            ['ip' => $request->ip()],
        );

        return back()
            ->with('newsletter_status', "You're on the list. We'll email you about new services and prices.")
            ->with('newsletter_scroll', true);
    }
}
