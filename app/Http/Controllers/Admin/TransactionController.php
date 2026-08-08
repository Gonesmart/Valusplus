<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\AdminMetrics;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function __construct(private readonly AdminMetrics $metrics) {}

    public function index(Request $request): View
    {
        $transactions = Transaction::query()
            ->with('user')
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search');
                $q->where('description', 'like', "%{$term}%")
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$term}%"));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('type', $request->string('status')))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.transactions.index', [
            'transactions' => $transactions,
            'types' => TransactionType::cases(),
            // KPI band — ledger row counts by type (single source).
            'kpiTotalTx' => $this->metrics->transactionCount(),
            'kpiPurchases' => $this->metrics->transactionCountByType(TransactionType::Purchase),
            'kpiDeposits' => $this->metrics->transactionCountByType(TransactionType::Deposit),
            'kpiRefunds' => $this->metrics->transactionCountByType(TransactionType::Refund),
            'toNgn' => fn (float $usd) => $this->metrics->toNgn($usd),
        ]);
    }
}
