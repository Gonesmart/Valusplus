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

        {{-- Bulk action bar. Row checkboxes below post to this form via the
             form= attribute (so the table's per-row edit forms aren't nested).
             Filters are carried as hidden fields so "select all matching" can
             re-resolve the exact filtered set on the server. --}}
        <form id="esim-bulk" method="POST" action="{{ route('admin.esim.plans.bulk') }}"
              class="mb-4 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
            @csrf
            <input type="hidden" name="search" value="{{ $search }}">
            <input type="hidden" name="provider" value="{{ $provider }}">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="select_all_matching" id="select-all-matching" value="0">

            <div class="flex flex-wrap items-center gap-3">
                <span class="text-sm text-slate-600"><span id="bulk-count" class="font-semibold text-slate-900">0</span> <span id="bulk-count-word">selected</span></span>
                <input type="text" name="markup" placeholder="Markup for batch, e.g. 50% (optional)" class="field-input w-56 py-1.5 text-sm">
                <button type="submit" name="action" value="activate" class="btn-primary py-1.5 text-sm" data-bulk-submit disabled>Activate selected</button>
                <button type="submit" name="action" value="deactivate" class="btn-secondary py-1.5 text-sm" data-bulk-submit disabled>Deactivate selected</button>
            </div>

            {{-- Appears when every row on the page is ticked and more plans match
                 the current filter than fit on one page. --}}
            <div id="match-row" class="mt-2 hidden text-xs text-slate-500">
                <span>All {{ $plans->count() }} on this page are selected.</span>
                <button type="button" id="match-select" class="font-medium text-pine underline">Select all {{ number_format($total) }} matching</button>
                <button type="button" id="match-clear" class="ml-2 hidden font-medium text-slate-500 underline">Clear selection</button>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="data-table w-full">
                <thead>
                    <tr>
                        <th class="w-8"><input type="checkbox" data-select-all class="rounded border-slate-300 text-pine focus:ring-pine" aria-label="Select all on this page"></th>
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
                                <input type="checkbox" name="plan_ids[]" value="{{ $plan->id }}" form="esim-bulk"
                                       data-bulk-cb class="rounded border-slate-300 text-pine focus:ring-pine">
                            </td>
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
                        <tr><td colspan="9" class="py-6 text-center text-sm text-slate-400">No plans yet. Sync a provider on the eSIM Providers page.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $plans->links() }}</div>
    </div>

    <script>
        (function () {
            const boxes = () => Array.from(document.querySelectorAll('[data-bulk-cb]'));
            const selectAll = document.querySelector('[data-select-all]');
            const count = document.getElementById('bulk-count');
            const countWord = document.getElementById('bulk-count-word');
            const submits = Array.from(document.querySelectorAll('[data-bulk-submit]'));
            const matchFlag = document.getElementById('select-all-matching');
            const matchRow = document.getElementById('match-row');
            const matchSelect = document.getElementById('match-select');
            const matchClear = document.getElementById('match-clear');
            const total = @json($total);
            const pageCount = boxes().length;
            let matching = false; // "all matching filter" mode

            function refresh() {
                const all = boxes();
                const n = all.filter(b => b.checked).length;
                const pageAllChecked = pageCount > 0 && n === pageCount;

                if (matching) {
                    count.textContent = total.toLocaleString();
                    countWord.textContent = 'selected (all matching)';
                } else {
                    count.textContent = n;
                    countWord.textContent = 'selected';
                }

                submits.forEach(b => b.disabled = !matching && n === 0);
                if (selectAll) {
                    selectAll.checked = pageAllChecked || matching;
                    selectAll.indeterminate = !matching && n > 0 && !pageAllChecked;
                }

                // Offer "select all matching" only when the whole page is ticked
                // and there's more beyond this page.
                const offer = pageAllChecked && total > pageCount;
                matchRow.classList.toggle('hidden', !(offer || matching));
                matchSelect.classList.toggle('hidden', matching);
                matchClear.classList.toggle('hidden', !matching);
            }

            function setMatching(on) {
                matching = on;
                matchFlag.value = on ? '1' : '0';
                if (on) boxes().forEach(b => { b.checked = true; });
                refresh();
            }

            if (selectAll) {
                selectAll.addEventListener('change', () => {
                    if (matching && !selectAll.checked) { setMatching(false); return; }
                    boxes().forEach(b => { b.checked = selectAll.checked; });
                    refresh();
                });
            }
            document.addEventListener('change', (e) => {
                if (e.target.matches('[data-bulk-cb]')) { if (matching) setMatching(false); else refresh(); }
            });
            matchSelect.addEventListener('click', () => setMatching(true));
            matchClear.addEventListener('click', () => { boxes().forEach(b => b.checked = false); setMatching(false); });

            document.getElementById('esim-bulk').addEventListener('submit', (e) => {
                if (matching && !confirm('Apply this to all ' + total.toLocaleString() + ' matching plans?')) {
                    e.preventDefault();
                }
            });

            refresh();
        })();
    </script>
</x-layouts.admin>
