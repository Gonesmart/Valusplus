<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Clear the notification badge. Stamps the user's read-marker to now, so
     * everything currently in the feed counts as read until a newer event
     * arrives. Works for both customers and admins.
     */
    public function markRead(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->notifications_read_at = now();
        $user->save();

        return back();
    }
}
