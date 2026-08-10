<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VendorApplicationStatus;
use App\Http\Controllers\Controller;
use App\Models\VendorApplication;
use App\Services\Marketplace\VendorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin review of vendor applications (MASTER §4). This is the ONLY place a
 * user is granted seller access, and it is always a manual decision, never
 * automatic.
 */
class VendorApplicationController extends Controller
{
    public function __construct(private readonly VendorService $vendors) {}

    public function index(Request $request): View
    {
        $status = (string) $request->input('status', 'pending');

        $applications = VendorApplication::query()
            ->with(['user', 'reviewer'])
            ->when(VendorApplicationStatus::tryFrom($status) !== null, fn ($q) => $q->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.vendors.applications', [
            'applications' => $applications,
            'status' => $status,
            'kpiPending' => VendorApplication::where('status', VendorApplicationStatus::Pending)->count(),
            'kpiVendors' => \App\Models\Vendor::count(),
        ]);
    }

    public function approve(Request $request, VendorApplication $application): RedirectResponse
    {
        if (! $application->isPending()) {
            return back()->with('error', 'This application has already been reviewed.');
        }

        $this->vendors->approve($application, $request->user());

        return back()->with('status', "Approved {$application->display_name} as a vendor.");
    }

    public function reject(Request $request, VendorApplication $application): RedirectResponse
    {
        if (! $application->isPending()) {
            return back()->with('error', 'This application has already been reviewed.');
        }

        $data = $request->validate(['admin_notes' => ['nullable', 'string', 'max:1000']]);

        $this->vendors->reject($application, $request->user(), $data['admin_notes'] ?? null);

        return back()->with('status', 'Application rejected.');
    }
}
