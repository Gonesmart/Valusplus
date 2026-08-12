<x-layouts.admin title="Vendor Payouts">
    <x-admin.page-header title="Vendor Payouts" subtitle="Settle vendor withdrawal requests by bank transfer">
        <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-2">
        <x-admin.kpi label="Requested Amount" :value="'₦'.number_format($kpiRequestedNgn, 2)" chip="to settle" gradient="#122f29">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Pending Requests" :value="number_format($kpiRequested)" chip="awaiting" delay="0.06s" gradient="#8c7146">
            <x-slot:icon><x-icon.clock class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <div class="card">
        <form method="GET" class="mb-4">
            <select name="status" class="field-input sm:max-w-xs" onchange="this.form.submit()">
                @foreach (['requested' => 'Requested', 'paid' => 'Paid', 'rejected' => 'Rejected', 'all' => 'All'] as $val => $label)
                    <option value="{{ $val }}" @selected($status === $val)>{{ $label }}</option>
                @endforeach
            </select>
        </form>

        @forelse ($payouts as $payout)
            <div class="rounded-[var(--radius-control)] border border-slate-200 p-4 {{ ! $loop->first ? 'mt-4' : '' }}">
                {{-- Details --}}
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-lg font-bold text-slate-900">₦{{ number_format((float) $payout->amount_ngn, 2) }}</p>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $payout->vendor?->display_name }} · {{ $payout->vendor?->user?->email }}</p>
                    </div>
                    @php($cls = match ($payout->status->value) {
                        'paid' => 'bg-emerald-100 text-emerald-700',
                        'rejected' => 'bg-rose-100 text-rose-600',
                        default => 'bg-amber-100 text-amber-700',
                    })
                    <span class="shrink-0 rounded-full px-3 py-1 text-xs font-medium {{ $cls }}">{{ $payout->status->label() }}</span>
                </div>

                <div class="mt-3 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-3 py-2">
                    <p class="text-[11px] font-medium text-slate-400">Pay to</p>
                    <p class="whitespace-pre-line text-sm text-slate-700">{{ $payout->destination }}</p>
                </div>

                <p class="mt-2 text-[11px] text-slate-400">
                    Requested {{ $payout->created_at->format('M j, Y g:ia') }}
                    @if ($payout->processed_at) · Processed {{ $payout->processed_at->format('M j, Y g:ia') }} @endif
                    @if ($payout->admin_notes) · {{ $payout->admin_notes }} @endif
                </p>

                @if ($payout->status->value === 'requested')
                    {{-- Action bar --}}
                    <div class="mt-4 flex flex-col gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:justify-end">
                        <form method="POST" action="{{ route('admin.marketplace.payouts.reject', $payout) }}"
                              onsubmit="return confirm('Reject this payout? The amount returns to the vendor balance.')">
                            @csrf
                            <button type="submit" class="w-full whitespace-nowrap rounded-[var(--radius-control)] border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-600 transition hover:bg-rose-50 sm:w-auto">Reject</button>
                        </form>
                        <form method="POST" action="{{ route('admin.marketplace.payouts.paid', $payout) }}"
                              onsubmit="return confirm('Mark this payout as paid? Confirm you have transferred the funds.')">
                            @csrf
                            <button type="submit" class="w-full whitespace-nowrap rounded-[var(--radius-control)] bg-pine px-4 py-2 text-sm font-semibold text-cream transition hover:opacity-90 sm:w-auto">Mark paid</button>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <p class="py-6 text-center text-sm text-slate-400">No payouts here.</p>
        @endforelse

        <div class="mt-4">{{ $payouts->links() }}</div>
    </div>
</x-layouts.admin>
