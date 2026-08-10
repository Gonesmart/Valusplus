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
            <div class="border-t border-slate-100 py-4 first:border-t-0 first:pt-0">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="font-medium text-slate-800">
                            Order #{{ $dispute->order_id }}
                            <span class="ml-1 text-xs text-slate-400">{{ $dispute->order?->product?->name }}</span>
                        </p>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Buyer: {{ $dispute->buyer?->email }} · Vendor: {{ $dispute->vendor?->display_name }}
                            · ₦{{ number_format((float) ($dispute->order?->amount_ngn ?? 0), 2) }}
                        </p>
                        <p class="mt-2 rounded-[var(--radius-control)] bg-slate-50 px-3 py-2 text-sm text-slate-600">{{ $dispute->reason }}</p>
                        @if ($dispute->status->isResolved())
                            <p class="mt-1 text-[11px] text-slate-400">
                                {{ $dispute->status->label() }} · {{ $dispute->resolved_at?->format('M j, Y g:ia') }}
                                @if ($dispute->resolution_notes) · {{ $dispute->resolution_notes }} @endif
                            </p>
                        @endif
                    </div>

                    <div class="shrink-0">
                        @if ($dispute->status->isActive())
                            <form method="POST" action="{{ route('admin.marketplace.disputes.resolve', $dispute) }}"
                                  class="flex flex-col items-stretch gap-2 sm:w-56"
                                  onsubmit="return confirm('Resolve this dispute? This moves money and cannot be undone.')">
                                @csrf
                                <input type="text" name="resolution_notes" class="field-input text-sm" placeholder="Note (optional)">
                                <div class="flex gap-2">
                                    <button type="submit" name="outcome" value="release"
                                            class="flex-1 rounded-[var(--radius-control)] bg-pine px-3 py-1.5 text-sm font-medium text-cream transition hover:opacity-90">Release to vendor</button>
                                    <button type="submit" name="outcome" value="refund"
                                            class="flex-1 rounded-[var(--radius-control)] border border-rose-200 px-3 py-1.5 text-sm font-medium text-rose-600 transition hover:bg-rose-50">Refund buyer</button>
                                </div>
                            </form>
                            @if ($dispute->status->value === 'open')
                                <form method="POST" action="{{ route('admin.marketplace.disputes.review', $dispute) }}" class="mt-2 text-right">
                                    @csrf
                                    <button type="submit" class="text-xs font-medium text-slate-500 hover:text-pine">Mark under review</button>
                                </form>
                            @endif
                        @else
                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">{{ $dispute->status->label() }}</span>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <p class="py-6 text-center text-sm text-slate-400">No disputes here.</p>
        @endforelse

        <div class="mt-4">{{ $disputes->links() }}</div>
    </div>
</x-layouts.admin>
