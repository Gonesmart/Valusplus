<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AdminMetrics;
use App\Services\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private readonly AdminMetrics $metrics) {}

    public function index(Request $request): View
    {
        $users = User::query()
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search');
                $q->where(fn ($s) => $s->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            // "Deletion requested" quick filter, and sort pending requests first
            // so they're easy to action.
            ->when($request->input('filter') === 'deletion_requested', fn ($q) => $q->whereNotNull('deletion_requested_at'))
            ->withCount('orders')
            // Total Spent = sum(user_price) over the user's orders, the SAME
            // aggregate AdminMetrics::userTotalSpentUsd()/topUsersBySpendUsd() use,
            // so this column reconciles exactly with the Analytics "Top Users" chart.
            ->withSum('orders as total_spent_usd', 'user_price')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            // KPI band, all from AdminMetrics. Total Balance is USD-origin
            // (users.balance), converted once via toNgn for display.
            'kpiTotalUsers' => $this->metrics->totalUsers(),
            'kpiActiveUsers' => $this->metrics->activeUsers(),
            'kpiTotalBalanceUsd' => $this->metrics->totalUserBalanceUsd(),
            'kpiAdmins' => $this->metrics->adminCount(),
            // Count of open deletion requests, drives the filter chip.
            'kpiDeletionRequests' => User::whereNotNull('deletion_requested_at')->count(),
            'activeFilter' => $request->input('filter'),
            'toNgn' => fn (float $usd) => $this->metrics->toNgn($usd),
        ]);
    }

    public function show(User $user): View
    {
        $user->load([
            'orders' => fn ($q) => $q->with(['service', 'country'])->latest()->limit(20),
            'deposits' => fn ($q) => $q->latest()->limit(20),
            'transactions' => fn ($q) => $q->latest()->limit(20),
        ]);

        return view('admin.users.show', [
            'user' => $user,
            'toNgn' => fn (float $usd) => $this->metrics->toNgn($usd),
        ]);
    }

    /**
     * Manual balance adjustment, entered by the admin in NAIRA (the only owner
     * currency for now). The amount is converted to USD at the current
     * effective rate before it touches the wallet, since balances are stored
     * in USD internally. Always through WalletService so it locks the row and
     * writes an audited Adjustment ledger entry with the admin's note and
     * identity. Never a direct balance edit.
     */
    public function adjustBalance(Request $request, User $user, WalletService $wallet, \App\Services\PricingCalculator $pricing): RedirectResponse
    {
        $validated = $request->validate([
            'amount_ngn' => ['required', 'numeric', 'not_in:0'],
            'note' => ['required', 'string', 'max:255'],
        ]);

        $amountNgn = (float) $validated['amount_ngn'];
        $amountUsd = $pricing->convertNgnToUsd($amountNgn);

        if ($amountUsd === 0.0) {
            return back()->with('error', 'That amount is too small to adjust at the current rate.');
        }

        $admin = $request->user();
        // Note records the NGN the admin actually entered, for the ledger.
        $description = 'Admin adjustment by '.$admin->name.' (#'.$admin->id.'): '
            .\App\Support\Money::ngn($amountNgn).' - '.$validated['note'];

        try {
            $wallet->adjust($user, $amountUsd, $description);
        } catch (\App\Exceptions\InsufficientBalanceException) {
            return back()->with('error', 'That debit would overdraw the user, adjustment not applied.');
        }

        return back()->with('status', 'Balance adjusted and recorded in the ledger.');
    }

    /**
     * Approve a customer's account-deletion request: de-identify + ban (via
     * User::anonymizeAndBan), preserving the financial ledger. Refuses admins,
     * and refuses while the wallet still holds money so a balance is never
     * silently wiped, zero it with an adjustment first.
     */
    public function approveDeletion(Request $request, User $user): RedirectResponse
    {
        if ($user->isAdmin()) {
            return back()->with('error', "Admin accounts can't be deleted here.");
        }

        if ((float) $user->balance > 0) {
            return back()->with('error', 'This user still has a wallet balance. Zero it (adjust to 0) before approving deletion.');
        }

        $email = $user->email;
        $user->anonymizeAndBan();

        AuditLog::record($request->user(), 'user.deletion_approved', $email);

        return back()->with('status', "Deletion approved. {$email} has been de-identified and their login disabled.");
    }

    /** Dismiss a deletion request without deleting the account. */
    public function dismissDeletion(Request $request, User $user): RedirectResponse
    {
        if ($user->hasRequestedDeletion()) {
            $user->forceFill(['deletion_requested_at' => null])->save();
            AuditLog::record($request->user(), 'user.deletion_dismissed', $user->email);
        }

        return back()->with('status', 'Deletion request dismissed.');
    }

    /**
     * Permanently delete a customer. The DB cascades their orders, transactions,
     * deposits, virtual accounts and favourites (foreign keys are
     * cascadeOnDelete), and audit-log rows are preserved with a null actor
     * (nullOnDelete). Guarded so an admin can neither delete themselves nor
     * another admin from here.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', "You can't delete your own account.");
        }

        if ($user->isAdmin()) {
            return back()->with('error', "Admin accounts can't be deleted here.");
        }

        $email = $user->email;
        $user->delete();

        AuditLog::record($request->user(), 'user.deleted', $email);

        return redirect()
            ->route('admin.users.index')
            ->with('status', "User {$email} was permanently deleted.");
    }
}
