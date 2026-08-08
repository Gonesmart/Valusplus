<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
            ->withCount('orders')
            // Total Spent = sum(user_price) over the user's orders — the SAME
            // aggregate AdminMetrics::userTotalSpentUsd()/topUsersBySpendUsd() use,
            // so this column reconciles exactly with the Analytics "Top Users" chart.
            ->withSum('orders as total_spent_usd', 'user_price')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            // KPI band — all from AdminMetrics. Total Balance is USD-origin
            // (users.balance), converted once via toNgn for display.
            'kpiTotalUsers' => $this->metrics->totalUsers(),
            'kpiActiveUsers' => $this->metrics->activeUsers(),
            'kpiTotalBalanceUsd' => $this->metrics->totalUserBalanceUsd(),
            'kpiAdmins' => $this->metrics->adminCount(),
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
     * Manual balance adjustment — always through WalletService so it locks the
     * row and writes an audited Adjustment ledger entry with the admin's note
     * and identity. Never a direct balance edit.
     */
    public function adjustBalance(Request $request, User $user, WalletService $wallet): RedirectResponse
    {
        $validated = $request->validate([
            'amount_usd' => ['required', 'numeric', 'not_in:0'],
            'note' => ['required', 'string', 'max:255'],
        ]);

        $admin = $request->user();
        $description = "Admin adjustment by {$admin->name} (#{$admin->id}): {$validated['note']}";

        try {
            $wallet->adjust($user, (float) $validated['amount_usd'], $description);
        } catch (\App\Exceptions\InsufficientBalanceException) {
            return back()->with('error', 'That debit would overdraw the user — adjustment not applied.');
        }

        return back()->with('status', 'Balance adjusted and recorded in the ledger.');
    }
}
