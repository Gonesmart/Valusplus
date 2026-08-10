<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EsimProvider;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\EsimPlan;
use App\Services\Esim\EsimPricing;
use App\Services\PricingCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Admin management of eSIM plans: map/activate synced plans and set per-plan
 * markup. Mirrors the SMS Services & Pricing page. provider_cost is read-only
 * (it comes from sync); the admin controls markup and active state, and
 * customer_price is recomputed from both.
 */
class EsimPlanController extends Controller
{
    public function __construct(
        private readonly EsimPricing $pricing,
        private readonly PricingCalculator $calc,
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $provider = (string) $request->input('provider', '');
        $status = (string) $request->input('status', '');

        $plans = EsimPlan::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('country_name', 'like', "%{$search}%")
                ->orWhere('region', 'like', "%{$search}%")
                ->orWhere('provider_plan_code', 'like', "%{$search}%")))
            ->when(in_array($provider, ['esim_access', 'esim_go'], true), fn ($q) => $q->where('provider', $provider))
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderByDesc('is_active')
            ->orderBy('provider_cost')
            ->paginate(25)
            ->withQueryString();

        return view('admin.esim.plans', [
            'plans' => $plans,
            'search' => $search,
            'provider' => $provider,
            'status' => $status,
            'pricing' => $this->pricing,
            'adminName' => fn (string $key) => EsimProvider::adminName($key),
        ]);
    }

    public function update(Request $request, EsimPlan $plan): RedirectResponse
    {
        $data = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
            'markup' => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $markup = $this->calc->parseMarkupInput($data['markup'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $plan->fill([
            'is_active' => (bool) ($data['is_active'] ?? false),
            'markup_type' => $markup['type'] ?? null,
            'markup_value' => $markup['value'] ?? null,
        ])->save();

        // Recompute the sell price from the (possibly changed) markup.
        $this->pricing->reprice($plan);

        AuditLog::record($request->user(), 'esim.plan_updated', "#{$plan->id} {$plan->name}");

        return back()->with('status', "Updated \"{$plan->name}\".");
    }

    /**
     * Bulk activate/deactivate the checkbox-selected plans, optionally applying
     * one markup to the whole batch. provider_cost is untouched; customer_price
     * is recomputed per plan from the resulting markup.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'plan_ids' => ['required', 'array', 'min:1'],
            'plan_ids.*' => ['integer'],
            'action' => ['required', 'in:activate,deactivate'],
            'markup' => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $markup = $this->calc->parseMarkupInput($data['markup'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $activate = $data['action'] === 'activate';
        $plans = EsimPlan::whereIn('id', $data['plan_ids'])->get();

        foreach ($plans as $plan) {
            $attributes = ['is_active' => $activate];

            // A markup entered on the bulk bar applies to every selected plan.
            if ($markup !== null) {
                $attributes['markup_type'] = $markup['type'];
                $attributes['markup_value'] = $markup['value'];
            }

            $plan->fill($attributes)->save();
            $this->pricing->reprice($plan);
        }

        $verb = $activate ? 'activated' : 'deactivated';
        AuditLog::record($request->user(), "esim.plans_bulk_{$verb}", $plans->count().' plan(s)');

        return back()->with('status', $plans->count()." plan(s) {$verb}".($markup !== null ? ', markup applied' : '').'.');
    }
}
