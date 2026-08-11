<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Mail\VendorAppliedAdminMail;
use App\Models\VendorApplication;
use App\Support\AdminNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The user-side "become a vendor" flow (MASTER §4). A normal user applies from
 * their dashboard; the application sits Pending until an admin approves. Never
 * auto-approved. The rights/anti-fraud attestation must be ticked to submit.
 */
class VendorApplicationController extends Controller
{
    public function create(): View
    {
        $this->assertEnabled();

        $user = Auth::user();

        return view('marketplace.vendor-apply', [
            'isVendor' => $user->isVendor(),
            // The latest application, so the page can show its status instead of
            // the form once submitted.
            'application' => $user->vendorApplications()->latest()->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->assertEnabled();

        $user = Auth::user();

        if ($user->isVendor()) {
            return redirect()->route('vendor.dashboard');
        }

        // Block a duplicate pending application.
        if ($user->vendorApplications()->where('status', 'pending')->exists()) {
            return redirect()->route('vendor.apply')->with('status', 'Your application is already under review.');
        }

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'product_type' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:2000'],
            'links' => ['nullable', 'string', 'max:2000'],
            'extra' => ['nullable', 'string', 'max:2000'],
            // Anti-fraud: must attest the right to resell before applying.
            'rights_attested' => ['accepted'],
        ]);

        $application = VendorApplication::create([
            'user_id' => $user->id,
            'display_name' => $data['display_name'],
            'product_type' => $data['product_type'],
            'description' => $data['description'],
            'links' => $data['links'] ?? null,
            'extra' => $data['extra'] ?? null,
            'rights_attested' => true,
            'status' => 'pending',
        ]);

        // Nudge admins by email; the in-app bell picks it up regardless.
        AdminNotifier::mail(new VendorAppliedAdminMail($application));

        return redirect()->route('vendor.apply')
            ->with('status', 'Application submitted. We review vendor applications manually, you will be notified once a decision is made.');
    }

    private function assertEnabled(): void
    {
        if (! config('marketplace.feature_enabled')) {
            throw new NotFoundHttpException;
        }
    }
}
