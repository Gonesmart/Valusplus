<x-layouts.admin title="Marketplace Disputes">
    <x-admin.page-header title="Marketplace Disputes" subtitle="Resolve buyer disputes for the vendor or the buyer">
        <x-slot:icon><x-icon.shield-check class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-2">
        <x-admin.kpi label="Active Disputes" :value="number_format($kpiActive)" chip="needs action" gradient="#8c7146">
            <x-slot:icon><x-icon.shield-check class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <div class="card">
        <form method="GET" class="mb-4">
            <select name="status" class="field-input sm:max-w-xs" onchange="this.form.submit()">
                @foreach (['open' => 'Open', 'under_review' => 'Under review', 'active' => 'All active', 'all' => 'All'] as $val => $label)
                    <option value="{{ $val }}" @selected($status === $val)>{{ $label }}</option>
                @endforeach
            </select>
        </form>

        @forelse ($disputes as $dispute)
            <div class="rounded-[var(--radius-control)] border border-slate-200 p-4 {{ ! $loop->first ? 'mt-4' : '' }}">
                {{-- Details --}}
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-800">
                            Order #{{ $dispute->order_id }}
                            <span class="ml-1 text-xs font-normal text-slate-400">{{ $dispute->order?->product?->name }}</span>
                        </p>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Buyer {{ $dispute->buyer?->email }} · Vendor {{ $dispute->vendor?->display_name }}
                        </p>
                    </div>
                    <span class="shrink-0 rounded-full bg-slate-100 px-3 py-1 text-sm font-semibold text-slate-700">₦{{ number_format((float) ($dispute->order?->amount_ngn ?? 0), 2) }}</span>
                </div>

                <p class="mt-3 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-3 py-2 text-sm text-slate-600">{{ $dispute->reason }}</p>

                @if ($dispute->status->isActive())
                    {{-- Action bar --}}
                    <div class="mt-4 border-t border-slate-100 pt-4">
                        <form method="POST" action="{{ route('admin.marketplace.disputes.resolve', $dispute) }}"
                              onsubmit="return confirm('Resolve this dispute? This moves money and cannot be undone.')">
                            @csrf
                            <input type="text" name="resolution_notes" class="field-input w-full text-sm" placeholder="Add a resolution note (optional)">
                            <div class="mt-3 flex flex-wrap gap-2">
                                <button type="submit" name="outcome" value="release"
                                        class="whitespace-nowrap rounded-[var(--radius-control)] bg-pine px-4 py-2 text-sm font-semibold text-cream transition hover:opacity-90">Release to vendor</button>
                                <button type="submit" name="outcome" value="refund"
                                        class="whitespace-nowrap rounded-[var(--radius-control)] border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-600 transition hover:bg-rose-50">Refund buyer</button>
                                @if ($dispute->status->value === 'open')
                                    <button type="submit" form="review-{{ $dispute->id }}"
                                            class="whitespace-nowrap rounded-[var(--radius-control)] border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 transition hover:bg-slate-50">Mark under review</button>
                                @endif
                            </div>
                        </form>
                        @if ($dispute->status->value === 'open')
                            <form id="review-{{ $dispute->id }}" method="POST" action="{{ route('admin.marketplace.disputes.review', $dispute) }}" class="hidden">
                                @csrf
                            </form>
                        @endif
                    </div>
                @else
                    <div class="mt-3 flex items-center gap-2 text-xs text-slate-400">
                        <span class="rounded-full bg-slate-100 px-2 py-0.5 font-medium text-slate-600">{{ $dispute->status->label() }}</span>
                        <span>{{ $dispute->resolved_at?->format('M j, Y g:ia') }}</span>
                        @if ($dispute->resolution_notes)<span>· {{ $dispute->resolution_notes }}</span>@endif
                    </div>
                @endif
            </div>
        @empty
            <p class="py-6 text-center text-sm text-slate-400">No disputes here.</p>
        @endforelse

        <div class="mt-4">{{ $disputes->links() }}</div>
    </div>
</x-layouts.admin>
