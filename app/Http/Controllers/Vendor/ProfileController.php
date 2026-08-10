<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Vendor profile (MASTER §3 VENDOR: "Vendor Profile"). A vendor edits their own
 * public display name + bio (shown on the storefront) and a saved default payout
 * account. Strictly scoped to the signed-in vendor, a vendor never touches
 * another vendor's profile.
 */
class ProfileController extends Controller
{
    public function edit(): View
    {
        return view('vendor.profile', ['vendor' => Auth::user()->vendor]);
    }

    public function update(Request $request): RedirectResponse
    {
        $vendor = Auth::user()->vendor;

        $data = $request->validate([
            'display_name' => ['required', 'string', 'min:2', 'max:100'],
            'bio' => ['nullable', 'string', 'max:500'],
            'payout_details' => ['nullable', 'string', 'max:500'],
        ]);

        $vendor->update($data);

        return back()->with('status', 'Profile updated.');
    }
}
