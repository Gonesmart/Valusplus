<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Provider;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CanonicalService;
use App\Models\Country;
use App\Models\Service;
use App\Models\ServicePricing;
use App\Models\Setting;
use App\Services\AdminMetrics;
use App\Services\CatalogMapper;
use App\Services\PricingCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ServiceController extends Controller
{
    public function __construct(
        private readonly PricingCalculator $pricing,
        private readonly AdminMetrics $metrics,
    ) {}

    public function index(Request $request): View
    {
        $sort = $request->input('sort');

        $services = $this->filteredQuery($request)
            ->with(['pricing' => fn ($q) => $q->orderBy('country_id'), 'canonicalService'])
            // Sorts by each service's cheapest pricing row (MIN, via a scalar
            // subquery) rather than a join, a join fanning out over every
            // matching pricing row would duplicate service rows in the page.
            ->when(
                in_array($sort, ['price_asc', 'price_desc'], true),
                fn ($q) => $q->orderBy(
                    ServicePricing::selectRaw('MIN(user_price)')->whereColumn('service_id', 'services.id'),
                    $sort === 'price_desc' ? 'desc' : 'asc',
                ),
                fn ($q) => $q->orderBy('name'),
            )
            ->paginate(20)
            ->withQueryString();

        return view('admin.services.index', [
            'services' => $services,
            'pricing' => $this->pricing,
            'providerName' => fn (string $p) => Provider::adminName($p),
            'providers' => Provider::cases(),
            // Country options narrow to the currently-filtered provider (if any), // a country only ever belongs to one provider, so showing every
            // provider's countries when one is already selected would just be noise.
            'countries' => Country::query()
                ->when($request->filled('provider'), fn ($q) => $q->where('provider', $request->input('provider')))
                ->orderBy('name')
                ->get(),
            // KPI band, Total Revenue reuses AdminMetrics::totalRevenueUsd(),
            // the SAME method Overview's revenue card uses (reconciles exactly).
            'kpiTotalServices' => $this->metrics->serviceCount(),
            'kpiActiveServices' => $this->metrics->activeServiceCount(),
            'kpiRevenueUsd' => $this->metrics->totalRevenueUsd(),
        ]);
    }

    public function edit(Service $service): View
    {
        $service->load(['pricing.country', 'canonicalService']);

        return view('admin.services.edit', [
            'service' => $service,
            'pricing' => $this->pricing,
            'defaultMarkup' => (float) Setting::get('default_markup_percentage', 0),
            'providerLabel' => Provider::adminName($service->provider),
            'canonicalServices' => CanonicalService::orderBy('name')->get(),
        ]);
    }

    /**
     * Kick off an on-demand catalogue sync for one provider. The larger
     * catalogues take minutes to pull and upsert, far longer than the web/proxy
     * timeout (a synchronous run 504s), so this records intent and spawns the
     * `catalog:sync` command DETACHED, returning immediately. That command runs
     * the same providers:sync the CLI uses, canonical-maps the new rows, and
     * writes its result back to the catalog_sync_status setting the panel shows.
     * New services always import inactive for review below.
     */
    public function sync(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider' => ['required', Rule::in(array_map(fn (Provider $p) => $p->value, Provider::cases()))],
        ]);

        $key = $validated['provider'];
        $label = Provider::adminName($key);

        // Record intent up front so the panel shows "running" the instant the
        // admin is redirected back, before the detached worker writes anything.
        Setting::set('catalog_sync_status', json_encode([
            'state' => 'running',
            'message' => "Syncing {$label}...",
            'at' => now()->toISOString(),
        ]));

        AuditLog::record($request->user(), 'catalog.sync_started', "[{$label}]");

        $this->spawnCatalogSync($key);

        return redirect()->route('admin.services.index')->with(
            'status',
            "Sync started for {$label}. New services import inactive and appear here within a minute, refresh to see them.",
        );
    }

    /**
     * Fire-and-forget the catalogue sync in a detached CLI process. No-op under
     * tests (they assert the recorded intent, not a real spawn) and if exec is
     * unavailable. Uses the configured CLI PHP binary because the web SAPI's
     * PHP_BINARY can be the FPM/LSAPI binary rather than a CLI one.
     */
    private function spawnCatalogSync(string $key): void
    {
        if (app()->runningUnitTests() || ! function_exists('exec')) {
            return;
        }

        $command = sprintf(
            '%s %s catalog:sync %s >> %s 2>&1 &',
            escapeshellarg((string) config('catalog.php_cli_binary')),
            escapeshellarg(base_path('artisan')),
            escapeshellarg($key),
            escapeshellarg(storage_path('logs/catalog-sync.log')),
        );

        exec($command);
    }

    /**
     * Auto-group the whole catalogue into canonical services by normalized
     * name (the unified-catalogue layer). Same CatalogMapper the `catalog:map`
     * command uses, so CLI and panel can't diverge. Fills only unmapped rows
     * (never overwrites a hand-corrected link); the CLI's --relink is
     * intentionally not exposed here, a blanket re-map is a deliberate,
     * rare CLI action, not a one-click one.
     */
    public function autoMap(Request $request, CatalogMapper $mapper): RedirectResponse
    {
        $result = $mapper->mapAll(relink: false);

        $summary = "Auto-map complete: {$result['canonicals_created']} canonical service(s) created, ".
            "{$result['services_linked']} service(s) linked.";

        AuditLog::record($request->user(), 'catalog.auto_mapped', $summary);

        return redirect()->route('admin.services.index')->with('status', $summary);
    }

    /**
     * Hand-correct one service's canonical link: pick an existing canonical
     * service, create a new one from a typed name, or unlink entirely. A typed
     * name wins over the select (find-or-create by normalized slug so it reuses
     * an existing canonical rather than duplicating it).
     */
    public function remapCanonical(Request $request, Service $service): RedirectResponse
    {
        $validated = $request->validate([
            'canonical_service_id' => ['nullable', 'integer', Rule::exists('canonical_services', 'id')],
            'new_canonical_name' => ['nullable', 'string', 'max:100'],
        ]);

        $newName = trim((string) ($validated['new_canonical_name'] ?? ''));

        if ($newName !== '') {
            $slug = CanonicalService::slugFor($newName);

            if ($slug === '') {
                return back()->with('error', 'That name has no letters or numbers to map on.');
            }

            $canonical = CanonicalService::firstOrCreate(
                ['slug' => $slug],
                ['name' => $newName, 'category' => $service->category, 'is_active' => true],
            );

            $service->update(['canonical_service_id' => $canonical->id]);
        } else {
            // Empty select unlinks; otherwise link to the chosen canonical.
            $service->update(['canonical_service_id' => $validated['canonical_service_id'] ?? null]);
        }

        AuditLog::record($request->user(), 'service.canonical_remapped', "Service #{$service->id} ({$service->name})");

        return redirect()->route('admin.services.edit', $service)->with('status', 'Canonical mapping updated.');
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            // Per service_pricing row: one text box, "25%" (percent) or
            // "500" (flat naira). Nullable → falls back to global default.
            'markup' => ['array'],
            'markup.*' => ['nullable', 'string', function ($attribute, $value, $fail) {
                if ($value === null || trim($value) === '') {
                    return;
                }

                try {
                    $this->pricing->parseMarkupInput($value);
                } catch (\InvalidArgumentException $e) {
                    $fail($e->getMessage());
                }
            }],
        ]);

        $service->update(['is_active' => (bool) $validated['is_active']]);

        // One transaction for the whole loop, without it, a mid-loop failure
        // (e.g. a DB-level rejection on one row) would leave the service
        // split across two markups: rows processed before the failure keep
        // the new value, rows after it keep the old one.
        DB::transaction(function () use ($validated, $service) {
            foreach ($validated['markup'] ?? [] as $pricingId => $rawMarkup) {
                $pricingRow = $service->pricing()->whereKey($pricingId)->first();
                if (! $pricingRow) {
                    continue;
                }

                $parsed = $this->pricing->parseMarkupInput($rawMarkup);
                $pricingRow->markup_value = $parsed['value'] ?? null;
                $pricingRow->markup_type = $parsed['type'] ?? 'percent';
                // Recompute via the SAME method bulk markup uses (PricingCalculator::
                // userPriceFor(), which reads markup_value/markup_type we just set
                // and falls back to the global default), one formula, one place,
                // so single-edit and bulk-edit can never silently diverge.
                $pricingRow->user_price = $this->pricing->userPriceFor($pricingRow);
                $pricingRow->save();
            }
        });

        return redirect()->route('admin.services.edit', $service)->with('status', 'Service and pricing updated.');
    }

    /**
     * Preview only, never mutates. Shows the admin exactly what bulkApply()
     * would do: the action, the value (for markup), and the affected count,
     * computed by the SAME selection-resolution query apply() will re-run.
     */
    public function bulkConfirm(Request $request): View
    {
        $validated = $this->validateBulkRequest($request);

        $query = $this->resolveSelection($request, $validated);

        $markup = $validated['action'] === 'markup'
            ? $this->pricing->parseMarkupInput($validated['markup_percent'])
            : null;

        return view('admin.services.bulk-confirm', [
            'action' => $validated['action'],
            'markupLabel' => $markup ? $this->formatMarkupLabel($markup) : null,
            'selectMode' => $validated['select_mode'],
            'affectedCount' => (clone $query)->count(),
            // Carried forward verbatim as hidden fields on the confirm page's form
            // so apply() re-resolves the identical selection rather than trusting
            // a list of IDs that may be stale by the time it's submitted.
            'formFields' => $request->only([
                'action', 'markup_percent', 'select_mode', 'service_ids',
                'provider', 'country_id', 'status', 'search',
            ]),
        ]);
    }

    /**
     * Re-validates and re-resolves the selection independently of bulkConfirm()
     *, never trusts a count or ID list computed earlier. activate/deactivate is
     * a single cheap bulk UPDATE; markup recomputes user_price for every
     * affected service_pricing row through PricingCalculator::
     * calculateUserPriceForMarkup() (the identical method update() now uses
     * via userPriceFor()), never a duplicated SQL formula that could drift
     * from it. Every apply writes one AuditLog row.
     *
     * markup is split into its own branch because, unlike the single-UPDATE
     * activate/deactivate path, it can fail PARTWAY through (applyMarkup()'s
     * per-chunk transactions), that outcome must never be flashed or
     * audit-logged as a plain success.
     */
    public function bulkApply(Request $request): RedirectResponse
    {
        $validated = $this->validateBulkRequest($request);
        $serviceIds = $this->resolveSelection($request, $validated)->pluck('id');

        if ($validated['action'] === 'markup') {
            return $this->applyBulkMarkupAndRedirect($request, $serviceIds, $validated['markup_percent']);
        }

        $active = $validated['action'] === 'activate';
        $summary = $this->applyActivation($serviceIds, $active);

        AuditLog::record($request->user(), $active ? 'service.bulk_activated' : 'service.bulk_deactivated', $summary);

        return redirect()->route('admin.services.index')->with('status', $summary);
    }

    /**
     * @param  Collection<int, int>  $serviceIds
     */
    private function applyBulkMarkupAndRedirect(Request $request, Collection $serviceIds, ?string $rawMarkup): RedirectResponse
    {
        $result = $this->applyMarkup($serviceIds, $this->pricing->parseMarkupInput($rawMarkup));

        // Distinct audit action on failure (never the success action with a
        // scary-sounding message), the log itself must be honest about
        // whether the markup actually applied, not just readable.
        AuditLog::record(
            $request->user(),
            $result['success'] ? 'service.bulk_markup_updated' : 'service.bulk_markup_partial_failure',
            $result['message'],
        );

        return redirect()->route('admin.services.index')
            ->with($result['success'] ? 'status' : 'error', $result['message']);
    }

    /**
     * @return array{action: string, markup_percent: ?string, select_mode: string}
     */
    private function validateBulkRequest(Request $request): array
    {
        return $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'markup'])],
            // Same "25%" (percent) or "500" (flat naira) syntax as the
            // per-service edit form, parseMarkupInput() rejects flat <= 0,
            // negative/out-of-range percent, and non-numeric input, so
            // there's no separate min/max rule to duplicate that here.
            'markup_percent' => ['required_if:action,markup', 'nullable', 'string', function ($attribute, $value, $fail) {
                try {
                    $parsed = $this->pricing->parseMarkupInput($value);
                } catch (\InvalidArgumentException $e) {
                    $fail($e->getMessage());

                    return;
                }

                if ($parsed === null) {
                    $fail('Enter a percentage like 25% or a flat naira amount like 500.');
                }
            }],
            'select_mode' => ['required', Rule::in(['page', 'all_filtered'])],
            'service_ids' => ['required_if:select_mode,page', 'array'],
            'service_ids.*' => ['integer', 'exists:services,id'],
            'provider' => ['nullable', 'string'],
            'country_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string'],
            'search' => ['nullable', 'string'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveSelection(Request $request, array $validated): Builder
    {
        if ($validated['select_mode'] === 'page') {
            return Service::query()->whereIn('id', $validated['service_ids'] ?? []);
        }

        return $this->filteredQuery($request);
    }

    /**
     * The SAME filter logic index() uses, keyed off identically-named inputs, * shared verbatim (not reimplemented) by the "all filtered" bulk-selection
     * path, via bulkConfirm()/bulkApply()'s hidden form fields carrying the same
     * provider/country_id/status/search names the index page's GET filters use.
     */
    private function filteredQuery(Request $request): Builder
    {
        return Service::query()
            // Plain input(), never string(), Request::string() returns a
            // Stringable OBJECT, and comparing that with === against a literal
            // (as the status filter below does) is always false regardless of
            // content, since an object can never be === to a string. That exact
            // bug silently filtered every "status=active" request as inactive.
            ->when($request->filled('provider'), fn ($q) => $q->where('provider', $request->input('provider')))
            ->when($request->filled('country_id'), fn ($q) => $q->whereHas(
                'pricing',
                fn ($qq) => $qq->where('country_id', $request->integer('country_id')),
            ))
            ->when($request->filled('status'), fn ($q) => $q->where('is_active', $request->input('status') === 'active'))
            // min_price/max_price both apply to the SAME pricing row inside one
            // whereHas, two separate whereHas calls would let a service with a
            // $1 row and a $100 row falsely match min=50&max=60 (each bound
            // satisfied by a different row, neither row actually in range).
            ->when($request->filled('min_price') || $request->filled('max_price'), fn ($q) => $q->whereHas(
                'pricing',
                function ($qq) use ($request) {
                    $qq->when($request->filled('min_price'), fn ($q2) => $q2->where('user_price', '>=', (float) $request->input('min_price')))
                        ->when($request->filled('max_price'), fn ($q2) => $q2->where('user_price', '<=', (float) $request->input('max_price')));
                },
            ))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->input('search');
                $q->where(fn ($s) => $s->where('name', 'like', "%{$term}%")
                    ->orWhere('provider_service_code', 'like', "%{$term}%"));
            });
    }

    /**
     * @param  Collection<int, int>  $serviceIds
     */
    private function applyActivation(Collection $serviceIds, bool $active): string
    {
        $count = Service::whereIn('id', $serviceIds)->update(['is_active' => $active]);

        return "{$count} service(s) ".($active ? 'activated' : 'deactivated').'.';
    }

    /**
     * @param  Collection<int, int>  $serviceIds
     * @param  array{value: float, type: string}  $markup
     * @return array{success: bool, message: string}
     */
    private function applyMarkup(Collection $serviceIds, array $markup): array
    {
        $rowCount = 0;
        $markupLabel = $this->formatMarkupLabel($markup);

        // cursor() keeps memory bounded even across 16k+ rows (Hero's largest
        // services alone can carry ~195 country rows each). Each row's
        // user_price goes through the same PricingCalculator::
        // calculateUserPriceForMarkup() update() uses, never a bulk SQL
        // expression duplicating that formula.
        //
        // Each 500-row chunk commits in its OWN transaction (deliberate, // holding row locks across every affected row for the whole
        // operation is a bigger risk than a partial apply on this
        // multi-admin, money-adjacent app). That means a failure partway
        // through leaves earlier chunks committed to the new markup and
        // later chunks still on the old one. The danger isn't the partial
        // apply itself, it's doing it SILENTLY, so a failure here is caught
        // and reported with an explicit re-run instruction rather than
        // surfacing as a bare, unexplained 500.
        try {
            ServicePricing::query()
                ->whereIn('service_id', $serviceIds)
                ->cursor()
                ->chunk(500)
                ->each(function ($chunk) use ($markup, &$rowCount) {
                    DB::transaction(function () use ($chunk, $markup, &$rowCount) {
                        foreach ($chunk as $pricingRow) {
                            $pricingRow->markup_value = $markup['value'];
                            $pricingRow->markup_type = $markup['type'];
                            $pricingRow->user_price = $this->pricing->calculateUserPriceForMarkup((float) $pricingRow->cost, $markup);
                            $pricingRow->save();
                            $rowCount++;
                        }
                    });
                });
        } catch (\Throwable $e) {
            report($e);

            return [
                'success' => false,
                'message' => "Bulk markup FAILED after updating only {$rowCount} pricing row(s) to {$markupLabel} markup. ".
                    'The catalogue may now be split across two markups, re-run this bulk action to finish applying it.',
            ];
        }

        return [
            'success' => true,
            'message' => "{$serviceIds->count()} service(s) set to {$markupLabel} markup ({$rowCount} pricing row(s) updated).",
        ];
    }

    /**
     * Shared by bulkConfirm()'s preview and applyMarkup()'s audit summary so
     * the two can never describe the same change differently.
     *
     * @param  array{value: float, type: string}  $markup
     */
    private function formatMarkupLabel(array $markup): string
    {
        $number = rtrim(rtrim(number_format($markup['value'], 2), '0'), '.');

        return $markup['type'] === 'flat' ? "₦{$number} flat" : "{$number}%";
    }
}
