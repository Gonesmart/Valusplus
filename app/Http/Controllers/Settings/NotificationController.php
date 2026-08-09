<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /**
     * Mark notifications read. With a "key", marks that single notification
     * (fired as the user clicks it). Without one, it's the bulk "mark all as
     * read": stamps the cutoff to now and clears the per-item keys. Either way
     * the feed only shows unread items, so read ones disappear. Returns JSON to
     * the click beacon, or redirects back for the form submit.
     */
    public function markRead(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $key = $request->string('key')->trim()->value();

        if ($key !== '') {
            $keys = $user->read_notifications ?? [];
            if (! in_array($key, $keys, true)) {
                $keys[] = $key;
                $user->read_notifications = $keys;
                $user->save();
            }
        } else {
            $user->notifications_read_at = now();
            $user->read_notifications = [];
            $user->save();
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back();
    }
}
