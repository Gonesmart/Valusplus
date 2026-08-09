<?php

namespace App\Http\Controllers;

use App\Enums\TransactionType;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function index(Request $request): View
    {
        // Clears the sidebar "new transactions" badge.
        $request->user()->markSectionSeen('transactions');

        $transactions = $request->user()->transactions()
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search');
                $q->where(fn ($sub) => $sub->where('description', 'like', "%{$term}%")
                    ->orWhere('id', $term));
            })
            ->when($request->filled('status'), function ($q) use ($request) {
                $q->where('type', $request->string('status'));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('transactions.index', [
            'transactions' => $transactions,
            'types' => TransactionType::cases(),
        ]);
    }
}
