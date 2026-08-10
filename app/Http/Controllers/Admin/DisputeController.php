<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DisputeStatus;
use App\Http\Controllers\Controller;
use App\Models\MarketplaceDispute;
use App\Services\Marketplace\DisputeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Admin resolution of marketplace disputes (MASTER §17). The admin decides for
 * the vendor (release the held earning) or the buyer (refund + revoke the
 * buyer's credential access). This is the only place a dispute is resolved.
 */
class DisputeController extends Controller
{
    public function __construct(private readonly DisputeService $disputes) {}

    public function index(Request $request): View
    {
        $status = (string) $request->input('status', 'open');

        $query = MarketplaceDispute::query()
            ->with(['order.product', 'buyer', 'vendor'])
            ->latest();

        if (in_array($status, ['open', 'under_review'], true)) {
            $query->where('status', $status);
        } elseif ($status === 'active') {
            $query->whereIn('status', ['open', 'under_review']);
        }

        return view('admin.marketplace.disputes', [
            'disputes' => $query->paginate(20)->withQueryString(),
            'status' => $status,
            'kpiActive' => MarketplaceDispute::whereIn('status', ['open', 'under_review'])->count(),
        ]);
    }

    public function review(Request $request, MarketplaceDispute $dispute): RedirectResponse
    {
        try {
            $this->disputes->markUnderReview($dispute, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Dispute marked under review.');
    }

    public function resolve(Request $request, MarketplaceDispute $dispute): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'in:release,refund'],
            'resolution_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $data['outcome'] === 'release'
                ? $this->disputes->resolveForVendor($dispute, $request->user(), $data['resolution_notes'] ?? null)
                : $this->disputes->resolveForBuyer($dispute, $request->user(), $data['resolution_notes'] ?? null);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = $data['outcome'] === 'release'
            ? 'Dispute resolved for the vendor; the earning has been released.'
            : 'Dispute resolved for the buyer; they have been refunded.';

        return back()->with('status', $message);
    }
}
