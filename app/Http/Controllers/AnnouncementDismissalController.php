<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnnouncementDismissalController extends Controller
{
    /**
     * Remembers the dismissal per-session, keyed to the announcement's current
     * version — an admin edit bumps the version, so a previously-dismissed
     * user sees the new content instead of it staying silently hidden.
     */
    public function store(Request $request): JsonResponse
    {
        $request->session()->put('announcement_dismissed_version', Announcement::current()->version);

        return response()->json(['dismissed' => true]);
    }
}
