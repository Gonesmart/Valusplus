<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ServiceController extends Controller
{
    public function index(Request $request): View
    {
        $services = Service::query()
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->string('search');
                $q->where(fn ($sub) => $sub->where('name', 'like', "%{$term}%")
                    ->orWhere('provider_service_code', 'like', "%{$term}%"));
            })
            ->when($request->filled('status'), function ($q) use ($request) {
                // input(), not string(): a Stringable === 'active' is always false
                // (object vs string), which would force every result to inactive.
                $q->where('is_active', $request->input('status') === 'active');
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('services.index', ['services' => $services]);
    }
}
