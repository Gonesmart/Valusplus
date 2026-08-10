<x-layouts.admin title="Services & Pricing">
    <x-admin.page-header title="Services & Pricing" subtitle="Provider cost, markup and final price · real supplier names">
        <x-slot:icon><x-icon.device-phone class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    {{-- Sync a provider's live catalogue on demand. Runs in the background
         (large catalogues exceed the request timeout); new services import
         inactive (activate them below). Read-only against the provider. --}}
    <div class="mb-4 rounded-[var(--radius-control)] border border-slate-200 bg-white px-5 py-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-semibold text-slate-800">Sync provider catalogue</p>
                <p class="text-xs text-slate-500">Import the latest services, countries and prices from a provider. Runs in the background, new services arrive <span class="font-medium text-slate-700">inactive</span> until you activate them below.</p>
            </div>
            <form method="POST" action="{{ route('admin.services.sync') }}" class="flex flex-wrap items-center gap-2">
                @csrf
                <select name="provider" required class="field-select sm:w-44">
                    <option value="" disabled selected>Choose provider…</option>
                    @foreach ($providers as $provider)
                        <option value="{{ $provider->value }}">{{ $provider->adminLabel() }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-primary">Sync now</button>
            </form>
        </div>
        @php($syncStatus = json_decode((string) \App\Models\Setting::get('catalog_sync_status'), true))
        @if (is_array($syncStatus) && ! empty($syncStatus['message']))
            <p class="mt-3 border-t border-slate-100 pt-3 text-xs {{ $syncStatus['state'] === 'failed' ? 'text-rose-600' : ($syncStatus['state'] === 'running' ? 'text-amber-600' : 'text-emerald-700') }}">
                <span class="font-medium">{{ $syncStatus['state'] === 'running' ? 'Sync running' : ($syncStatus['state'] === 'failed' ? 'Last sync failed' : 'Last sync') }}:</span>
                {{ $syncStatus['message'] }}
                @if (! empty($syncStatus['at'])) ({{ \Illuminate\Support\Carbon::parse($syncStatus['at'])->diffForHumans() }}) @endif
            </p>
        @endif
    </div>

    {{-- Unified catalogue: group every provider's service rows into one
         canonical item (by normalized name) so the storefront can show a
         service once. Only fills unmapped rows; hand-corrections on the edit
         page are never overwritten. --}}
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius-control)] border border-slate-200 bg-white px-5 py-4">
        <div>
            <p class="text-sm font-semibold text-slate-800">Unified catalogue</p>
            <p class="text-xs text-slate-500">Group provider services into canonical items by name. Review or correct any mapping on a service's Edit page.</p>
        </div>
        <form method="POST" action="{{ route('admin.services.auto-map') }}">
            @csrf
            <button type="submit" class="btn-primary">Auto-map catalogue</button>
        </form>
    </div>

    <!-- KPI band · Total Revenue reuses Overview's revenue source (reconciles exactly) -->
    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-3">
        <x-admin.kpi label="Total Services" :value="number_format($kpiTotalServices)" chip="catalog" delay="0s"
            gradient="#122f29">
            <x-slot:icon><x-icon.device-phone class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Active" :value="number_format($kpiActiveServices)" chip="live" delay="0.06s"
            gradient="#2a5a4e">
            <x-slot:icon><x-icon.check class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Total Revenue" :value="\App\Support\Money::ngn($pricing->convertUsdToNgn((float) $kpiRevenueUsd))" chip="all orders" delay="0.12s"
            gradient="#8c7146">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <x-list-card search-placeholder="Search service or code..."
        :statuses="['active' => 'Active', 'inactive' => 'Inactive']">
        <x-slot:filters>
            <select name="provider" class="field-select sm:w-44">
                <option value="">All Providers</option>
                @foreach ($providers as $provider)
                    <option value="{{ $provider->value }}" @selected(request('provider') === $provider->value)>{{ $provider->adminLabel() }}</option>
                @endforeach
            </select>
            <select name="country_id" class="field-select sm:w-44">
                <option value="">All Countries</option>
                @foreach ($countries as $country)
                    <option value="{{ $country->id }}" @selected((string) request('country_id') === (string) $country->id)>{{ $country->name }}</option>
                @endforeach
            </select>
            <input type="number" name="min_price" step="0.01" min="0" placeholder="Min price"
                   value="{{ request('min_price') }}" class="field-input sm:w-28">
            <input type="number" name="max_price" step="0.01" min="0" placeholder="Max price"
                   value="{{ request('max_price') }}" class="field-input sm:w-28">
            <select name="sort" class="field-select sm:w-40">
                <option value="">Sort</option>
                <option value="price_asc" @selected(request('sort') === 'price_asc')>Price: Low to High</option>
                <option value="price_desc" @selected(request('sort') === 'price_desc')>Price: High to Low</option>
            </select>
        </x-slot:filters>

        {{-- Bulk action form wraps the table, separate from list-card's own GET
             filter form above (siblings, not nested). Current filters are carried
             as hidden fields so "select all matching filters" re-resolves the
             identical query server-side in bulkConfirm()/bulkApply(). --}}
        <form method="POST" action="{{ route('admin.services.bulk.confirm') }}" data-bulk-form>
            @csrf
            <input type="hidden" name="provider" value="{{ request('provider') }}">
            <input type="hidden" name="country_id" value="{{ request('country_id') }}">
            <input type="hidden" name="status" value="{{ request('status') }}">
            <input type="hidden" name="search" value="{{ request('search') }}">
            <input type="hidden" name="select_mode" value="page" data-select-mode-input>
            <input type="hidden" name="action" value="" data-bulk-action-input>
            <input type="hidden" name="markup_percent" value="" data-bulk-markup-input>

            {{-- Bulk toolbar, hidden until at least one row is checked. --}}
            <div class="hidden items-center gap-2 border-b border-slate-100 bg-[var(--zone-accent-soft)] px-6 py-3" data-bulk-toolbar>
                <span class="text-sm font-medium text-slate-700" data-bulk-selection-summary></span>
                @if ($services->total() > $services->count())
                    <button type="button" class="text-sm font-medium underline" style="color: var(--zone-primary);" data-select-all-filtered>
                        Select all {{ number_format($services->total()) }} matching these filters
                    </button>
                @endif
                <span class="ml-auto flex flex-wrap items-center gap-2">
                    <button type="submit" class="btn-secondary" data-bulk-submit="activate">Activate</button>
                    <button type="submit" class="btn-secondary" data-bulk-submit="deactivate">Deactivate</button>
                    <span class="flex items-center gap-1">
                        {{-- type="text", not "number", a number input silently strips a
                             trailing '%', and % vs no-% is the only percent/flat signal. --}}
                        <input type="text" placeholder="25% or 500" title="25% for a percentage, or 500 for a flat ₦500 margin."
                               class="field-input w-28" data-markup-percent-field>
                        <button type="submit" class="btn-primary" data-bulk-submit="markup">Set Markup</button>
                    </span>
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="w-10"><input type="checkbox" data-select-all-page aria-label="Select all on this page"></th>
                            <th>Service</th><th>Canonical</th><th>Code</th><th>Provider</th><th>Cost</th><th>Markup</th><th>Final</th><th>TTL</th><th>Status</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($services as $service)
                            @php($p = $service->pricing->first())
                            <tr>
                                <td><input type="checkbox" name="service_ids[]" value="{{ $service->id }}" class="row-checkbox" data-row-checkbox></td>
                                <td class="font-medium text-slate-800">{{ $service->name }}</td>
                                <td>
                                    @if ($service->canonicalService)
                                        <span class="pill pill-blue">{{ $service->canonicalService->name }}</span>
                                    @else
                                        <span class="text-xs text-slate-300">unmapped</span>
                                    @endif
                                </td>
                                <td class="font-mono text-xs">{{ $service->provider_service_code }}</td>
                                <td><span class="pill pill-slate">{{ $providerName($service->provider) }}</span></td>
                                <td class="text-slate-600">{{ $p ? \App\Support\Money::ngn($pricing->convertUsdToNgn((float) $p->cost)) : ', ' }}</td>
                                <td class="text-slate-600">
                                    @if ($p)
                                        {{ rtrim(rtrim(number_format((float) ($p->markup_value ?? \App\Models\Setting::get('default_markup_percentage', 0)), 2), '0'), '.') }}%
                                        @if ($p->markup_value !== null) <span class="pill pill-blue ml-1">override</span> @endif
                                    @else, @endif
                                </td>
                                <td class="font-semibold text-slate-800">{{ $p ? \App\Support\Money::ngn($pricing->convertUsdToNgn((float) $p->user_price)) : ', ' }}</td>
                                <td class="text-slate-500">10 to 20 min</td>
                                <td>
                                    @if ($service->is_active)
                                        <span class="pill pill-green">Active</span>
                                    @else <span class="pill pill-rose">Inactive</span> @endif
                                </td>
                                <td class="text-right"><a href="{{ route('admin.services.edit', $service) }}" class="btn-secondary">Edit</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="11" class="px-6 py-6 text-center text-slate-400">No services.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </form>
        <div class="px-6 py-4">{{ $services->links() }}</div>
    </x-list-card>
</x-layouts.admin>
