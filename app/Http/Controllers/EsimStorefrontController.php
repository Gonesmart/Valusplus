<?php

namespace App\Http\Controllers;

use App\Models\EsimPlan;
use App\Models\Setting;
use App\Services\Esim\EsimPricing;
use App\Services\Esim\EsimProviderManager;
use App\Support\CountryNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    /** Duration filter options, in days. */
    private const DURATIONS = [1, 3, 7, 30, 60, 90];

    public function __construct(
        private readonly EsimProviderManager $providers,
        private readonly EsimPricing $pricing,
    ) {}

    public function index(Request $request): View
    {
        $this->assertEnabled();

        if ($this->isComingSoon()) {
            return view('esim.coming-soon');
        }

        $enabled = $this->providers->enabledKeys();

        // Destination filter options: distinct active countries + regions, with
        // provider naming variants (US/USA, UK/GB) folded into one entry.
        $base = EsimPlan::query()->active()->whereIn('provider', $enabled);

        $countries = (clone $base)->whereNotNull('country_name')->distinct()
            ->get(['country_name', 'country_code'])
            ->map(fn ($r) => CountryNormalizer::canonical($r->country_name, $r->country_code));
        $regions = (clone $base)->whereNotNull('region')->distinct()->pluck('region');

        // Each option keeps its raw value (what the filter matches on) but gets a
        // readable label + flag: a single country shows its name/flag, a raw code
        // list ("NO,DE,BE,...") becomes a region label like "Europe 35+ areas".
        $destinations = $countries->merge($regions)->filter()->unique()
            ->map(fn ($value) => \App\Support\EsimDestination::describe($value))
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $selected = (string) $request->query('destination', '');
        $search = trim((string) $request->query('q', ''));
        $duration = (string) $request->query('duration', '');

        $query = (clone $base);

        if ($selected !== '') {
            // Match every naming variant of the picked country (name or ISO code)
            // so a folded destination gathers all its plans, plus region names.
            $aliases = CountryNormalizer::aliases($selected);
            $codes = CountryNormalizer::codes($selected);
            $query->where(function ($q) use ($aliases, $codes, $selected) {
                $q->whereIn(DB::raw('LOWER(TRIM(country_name))'), $aliases)
                    ->orWhere('region', $selected);
                if ($codes !== []) {
                    $q->orWhereIn('country_code', $codes);
                }
            });
        }

        if ($duration !== '' && ctype_digit($duration)) {
            $query->where('duration_days', (int) $duration);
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
            'duration' => $duration,
            'durations' => self::DURATIONS,
            'plans' => $plans,
            'pricing' => $this->pricing,
        ]);
    }

    public function show(EsimPlan $plan): View|RedirectResponse
    {
        $this->assertEnabled();

        if ($this->isComingSoon()) {
            return redirect()->route('esim.index');
        }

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

    /**
     * eSIM "coming soon" holding state, toggled from admin Settings. Admins
     * bypass it so they can preview the live storefront before flipping it off.
     */
    private function isComingSoon(): bool
    {
        return (bool) (int) Setting::get('esim_coming_soon', 0)
            && ! auth()->user()?->isAdmin();
    }
}
