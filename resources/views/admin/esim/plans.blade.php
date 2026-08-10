<x-layouts.admin title="eSIM Plans">
    <x-admin.page-header title="eSIM Plans" subtitle="Map, price, and activate synced eSIM plans">
        <x-slot:icon><x-icon.device-phone class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="card">
        <form method="GET" class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="min-w-0 flex-1">
                <label class="field-label">Search</label>
                <input type="text" name="search" value="{{ $search }}" placeholder="Plan, country, or code..." class="field-input">
            </div>
            <div>
                <label class="field-label">Provider</label>
                <select name="provider" class="field-input">
                    <option value="">All</option>
                    <option value="esim_access" @selected($provider === 'esim_access')>eSIM Access</option>
                    <option value="esim_go" @selected($provider === 'esim_go')>eSIM Go</option>
                </select>
            </div>
            <div>
                <label class="field-label">Status</label>
                <select name="status" class="field-input">
                    <option value="">All</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-secondary shrink-0">Filter</button>
        </form>

        <div class="overflow-x-auto">
            <table class="data-table w-full">
                <thead>
                    <tr>
                        <th>Plan</th>
                        <th>Provider</th>
                        <th>Data / Validity</th>
                        <th>Cost</th>
                        <th>Sell</th>
                        <th>Markup</th>
                        <th>Active</th>
                        <th class="text-right">Save</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($plans as $plan)
                        @php($fid = 'plan-'.$plan->id)
                        <tr>
                            <td>
                                <div class="font-medium text-slate-800">{{ $plan->name }}</div>
                                <div class="text-xs text-slate-400">{{ $plan->country_name ?? $plan->region ?? '—' }} · <span class="font-mono">{{ $plan->provider_plan_code }}</span></div>
                                {{-- Form lives here (valid inside a td); cells below post to it via the form= attribute. --}}
                                <form id="{{ $fid }}" method="POST" action="{{ route('admin.esim.plans.update', $plan) }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="is_active" value="0" form="{{ $fid }}">
                                </form>
                            </td>
                            <td class="text-xs text-slate-500">{{ $adminName($plan->provider) }}</td>
                            <td class="text-xs text-slate-600">{{ $plan->dataLabel() }} · {{ $plan->durationLabel() }}</td>
                            <td class="text-xs text-slate-500">${{ number_format((float) $plan->provider_cost, 4) }}</td>
                            <td class="text-xs font-semibold text-slate-700">{{ \App\Support\Money::ngnFromUsd((float) $plan->customer_price) }}</td>
                            <td>
                                <input type="text" name="markup" form="{{ $fid }}"
                                       value="{{ $plan->markup_value !== null ? (rtrim(rtrim(number_format((float) $plan->markup_value, 2), '0'), '.').($plan->markup_type === 'percent' ? '%' : '')) : '' }}"
                                       placeholder="default" class="field-input w-24 py-1 text-xs">
                            </td>
                            <td>
                                <input type="checkbox" name="is_active" value="1" form="{{ $fid }}" @checked($plan->is_active)
                                       class="rounded border-slate-300 text-pine focus:ring-pine">
                            </td>
                            <td class="text-right">
                                <button type="submit" form="{{ $fid }}" class="btn-secondary py-1 text-xs">Save</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-6 text-center text-sm text-slate-400">No plans yet. Sync a provider on the eSIM Providers page.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $plans->links() }}</div>
    </div>
</x-layouts.admin>
