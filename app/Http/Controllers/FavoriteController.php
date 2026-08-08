<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    public function toggle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'service_id' => ['required', 'integer', 'exists:services,id'],
        ]);

        $user = $request->user();
        $existing = $user->favorites()->where('service_id', $validated['service_id'])->first();

        if ($existing) {
            $existing->delete();

            return response()->json(['status' => 'removed']);
        }

        $user->favorites()->create(['service_id' => $validated['service_id']]);

        return response()->json(['status' => 'added']);
    }
}
