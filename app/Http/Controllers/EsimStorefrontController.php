<?php

namespace App\Http\Controllers;

use App\Models\EsimPlan;
use App\Services\Esim\EsimPricing;
use App\Services\Esim\EsimProviderManager;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Customer eSIM storefront: one catalogue of data plans, filterable by
 * destination. Providers are NEVER shown, plans from every enabled upstream
 * appear as one unified list (EsimProvider masks them all as "Global eSIM").
 * Prices display in NGN; the underlying provider/cost stays server-side.
 */
class EsimStorefrontController extends Controller
{
    private const MAX_ITEMS = 60;

    public function __construct(
        private readonly EsimProviderManager $providers,
        private readonly EsimPricing $pricing,
    ) {}

    public function index(Request $request): View
    {
        $this->assertEnabled();

        $enabled = $this->providers->enabledKeys();

        // Destination filter options: distinct active countries + regions.
        $base = EsimPlan::query()->active()->whereIn('provider', $enabled);

        $countries = (clone $base)->whereNotNull('country_name')->distinct()->pluck('country_name');
        $regions = (clone $base)->whereNotNull('region')->distinct()->pluck('region');
        $destinations = $countries->merge($regions)->filter()->unique()->sort()->values();

        $selected = (string) $request->query('destination', '');
        $search = trim((string) $request->query('q', ''));

        $query = (clone $base);

        if ($selected !== '') {
            $query->where(fn ($q) => $q->where('country_name', $selected)->orWhere('region', $selected));
        }

        if ($search !== '') {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhere('country_name', 'like', "%{$search}%")
                ->orWhere('region', 'like', "%{$search}%"));
        }

        $plans = $query->orderBy('provider_cost')->limit(self::MAX_ITEMS)->get();

        return view('esim.index', [
            'destinations' => $destinations,
            'selected' => $selected,
            'search' => $search,
            'plans' => $plans,
            'pricing' => $this->pricing,
        ]);
    }

    public function show(EsimPlan $plan): View
    {
        $this->assertEnabled();

        if (! $plan->is_active || ! in_array($plan->provider, $this->providers->enabledKeys(), true)) {
            throw new NotFoundHttpException;
        }

        return view('esim.show', [
            'plan' => $plan,
            'pricing' => $this->pricing,
        ]);
    }

    private function assertEnabled(): void
    {
        if (! config('esim.feature_enabled')) {
            throw new NotFoundHttpException;
        }
    }
}
