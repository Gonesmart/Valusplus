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
        $filters = $this->filters($request);

        $matching = $this->filteredQuery($filters);
        $total = (clone $matching)->count();

        $plans = $matching
            ->orderByDesc('is_active')
            ->orderBy('provider_cost')
            ->paginate(25)
            ->withQueryString();

        return view('admin.esim.plans', [
            'plans' => $plans,
            'total' => $total,
            'search' => $filters['search'],
            'provider' => $filters['provider'],
            'status' => $filters['status'],
            'pricing' => $this->pricing,
            'adminName' => fn (string $key) => EsimProvider::adminName($key),
        ]);
    }

    /**
     * @return array{search: string, provider: string, status: string}
     */
    private function filters(Request $request): array
    {
        return [
            'search' => trim((string) $request->input('search', '')),
            'provider' => (string) $request->input('provider', ''),
            'status' => (string) $request->input('status', ''),
        ];
    }

    /**
     * The single filtered query used by both the list and "select all matching",
     * so the bulk action targets exactly what the admin is looking at.
     *
     * @param  array{search: string, provider: string, status: string}  $filters
     * @return \Illuminate\Database\Eloquent\Builder<EsimPlan>
     */
    private function filteredQuery(array $filters)
    {
        return EsimPlan::query()
            ->when($filters['search'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$filters['search']}%")
                ->orWhere('country_name', 'like', "%{$filters['search']}%")
                ->orWhere('region', 'like', "%{$filters['search']}%")
                ->orWhere('provider_plan_code', 'like', "%{$filters['search']}%")))
            ->when(in_array($filters['provider'], ['esim_access', 'esim_go'], true), fn ($q) => $q->where('provider', $filters['provider']))
            ->when($filters['status'] === 'active', fn ($q) => $q->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($q) => $q->where('is_active', false));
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
     * Bulk activate/deactivate plans, optionally applying one markup to the
     * whole batch. Targets either the checkbox-selected ids, or, when
     * select_all_matching is set, EVERY plan matching the current filter
     * (across pagination). provider_cost is untouched.
     *
     * The is_active flip is one query (instant for any size); a batch markup
     * then recomputes customer_price per plan in chunks (synced plans already
     * carry a price, so activating without a new markup needs no recompute).
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'select_all_matching' => ['nullable', 'boolean'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer'],
            'action' => ['required', 'in:activate,deactivate'],
            'markup' => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $markup = $this->calc->parseMarkupInput($data['markup'] ?? null);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $selectAll = (bool) ($data['select_all_matching'] ?? false);

        if (! $selectAll && empty($data['plan_ids'])) {
            return back()->with('error', 'Select at least one plan first.');
        }

        // Resolve the target set: the whole filtered query, or the ticked ids.
        $base = $selectAll
            ? $this->filteredQuery($this->filters($request))
            : EsimPlan::query()->whereIn('id', $data['plan_ids']);

        $ids = (clone $base)->pluck('id');
        $count = $ids->count();

        if ($count === 0) {
            return back()->with('error', 'No plans matched your selection.');
        }

        $activate = $data['action'] === 'activate';

        // One fast query for the active flag, regardless of how many rows.
        EsimPlan::query()->whereIn('id', $ids)->update(['is_active' => $activate]);

        // A batch markup applies to every targeted plan; recompute prices in
        // chunks so a large selection never exhausts memory.
        if ($markup !== null) {
            EsimPlan::query()->whereIn('id', $ids)->update([
                'markup_type' => $markup['type'],
                'markup_value' => $markup['value'],
            ]);

            EsimPlan::query()->whereIn('id', $ids)->chunkById(200, function ($chunk) {
                foreach ($chunk as $plan) {
                    $this->pricing->reprice($plan);
                }
            });
        }

        $verb = $activate ? 'activated' : 'deactivated';
        AuditLog::record($request->user(), "esim.plans_bulk_{$verb}", "{$count} plan(s)".($selectAll ? ' (all matching)' : ''));

        return back()->with('status', "{$count} plan(s) {$verb}".($markup !== null ? ', markup applied' : '').'.');
    }
}
