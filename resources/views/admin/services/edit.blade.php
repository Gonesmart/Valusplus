<x-layouts.admin title="Edit Service">
    <div class="mx-auto max-w-3xl">
        <a href="{{ route('admin.services.index') }}" class="mb-4 inline-block text-sm text-slate-500 hover:text-slate-700">&larr; Back to Services</a>

        <form method="POST" action="{{ route('admin.services.update', $service) }}" class="space-y-6">
            @csrf
            @method('PUT')

            <div class="card">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 class="text-lg font-bold text-slate-900">{{ $service->name }}</h1>
                        <p class="text-sm text-slate-500">Code <span class="font-mono">{{ $service->provider_service_code }}</span> · Provider <span class="font-semibold">{{ $providerLabel }}</span></p>
                    </div>
                    <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" @checked($service->is_active) class="rounded border-slate-300">
                        Active
                    </label>
                </div>
            </div>

            <div class="list-card">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h2 class="text-sm font-semibold text-slate-900">Per-country pricing</h2>
                    <p class="text-xs text-slate-400">
                        Leave markup blank to use the global default ({{ number_format($defaultMarkup, 2) }}%).
                        25% for a percentage, or 500 for a flat ₦500 margin. Final price recalculates on save.
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr><th>Country</th><th>Cost</th><th>Markup override</th><th>Current final</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($service->pricing as $p)
                                <tr>
                                    <td class="font-medium text-slate-800">{{ $p->country->name }}</td>
                                    <td class="text-slate-600">{{ \App\Support\Money::ngn($pricing->convertUsdToNgn((float) $p->cost)) }}</td>
                                    <td>
                                        {{--
                                            Re-populated WITH the '%' suffix for a percent-type override, re-saving an untouched field must not silently flip it to flat
                                            (a bare number with no suffix means flat, per parseMarkupInput()).
                                        --}}
                                        <input type="text" name="markup[{{ $p->id }}]"
                                               value="{{ $p->markup_value !== null ? rtrim(rtrim(number_format((float) $p->markup_value, 2), '0'), '.').($p->markup_type === 'flat' ? '' : '%') : '' }}"
                                               placeholder="{{ number_format($defaultMarkup, 2) }}% (default)"
                                               class="field-input max-w-[9rem]">
                                        @error("markup.{$p->id}")
                                            <p class="field-error">{{ $message }}</p>
                                        @enderror
                                    </td>
                                    <td class="font-semibold text-slate-800">{{ \App\Support\Money::ngn($pricing->convertUsdToNgn((float) $p->user_price)) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-6 py-5 text-center text-slate-400">No pricing rows.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary">Save changes</button>
            </div>
        </form>

        {{-- Separate form (HTML forms can't nest): the canonical mapping is
             independent of the is_active/markup save above. --}}
        <form method="POST" action="{{ route('admin.services.canonical', $service) }}" class="card mt-6 space-y-4">
            @csrf
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Canonical service</h2>
                <p class="text-xs text-slate-400">
                    Which unified item this provider service belongs to. The storefront shows one entry per
                    canonical service and buys the cheapest in-stock provider. Currently:
                    <span class="font-semibold text-slate-700">{{ $service->canonicalService?->name ?? 'unmapped' }}</span>.
                </p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block">
                    <span class="field-label">Existing canonical</span>
                    <select name="canonical_service_id" class="field-select">
                        <option value="">— Unmapped —</option>
                        @foreach ($canonicalServices as $c)
                            <option value="{{ $c->id }}" @selected($service->canonical_service_id === $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="field-label">Or create new from name</span>
                    <input type="text" name="new_canonical_name" maxlength="100" placeholder="e.g. WhatsApp" class="field-input">
                    <span class="mt-1 block text-xs text-slate-400">A typed name wins over the dropdown, and reuses a matching canonical if one exists.</span>
                </label>
            </div>
            @error('canonical_service_id') <p class="field-error">{{ $message }}</p> @enderror
            @error('new_canonical_name') <p class="field-error">{{ $message }}</p> @enderror
            <div class="flex justify-end">
                <button type="submit" class="btn-secondary">Update mapping</button>
            </div>
        </form>
    </div>
</x-layouts.admin>
