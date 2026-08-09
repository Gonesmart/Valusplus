<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DepositController extends Controller
{
    public function index(Request $request): View
    {
        // Clears the sidebar "new deposits" badge.
        $request->user()->markSectionSeen('deposits');

        $deposits = $request->user()->deposits()
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search');
                $q->where(fn ($sub) => $sub->where('gateway_reference', 'like', "%{$term}%")
                    ->orWhere('gateway', 'like', "%{$term}%"));
            })
            ->when($request->filled('status'), function ($q) use ($request) {
                $q->where('status', $request->string('status'));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('deposits.index', ['deposits' => $deposits]);
    }
}
