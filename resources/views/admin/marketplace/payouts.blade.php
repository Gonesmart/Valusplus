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
            <div class="border-t border-slate-100 py-4 first:border-t-0 first:pt-0">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="font-medium text-slate-800">
                            ₦{{ number_format((float) $payout->amount_ngn, 2) }}
                            <span class="ml-1 text-xs text-slate-400">{{ $payout->vendor?->display_name }} · {{ $payout->vendor?->user?->email }}</span>
                        </p>
                        <p class="mt-2 whitespace-pre-line rounded-[var(--radius-control)] bg-slate-50 px-3 py-2 text-sm text-slate-600">{{ $payout->destination }}</p>
                        <p class="mt-1 text-[11px] text-slate-400">
                            Requested {{ $payout->created_at->format('M j, Y g:ia') }}
                            @if ($payout->processed_at) · Processed {{ $payout->processed_at->format('M j, Y g:ia') }} @endif
                            @if ($payout->admin_notes) · {{ $payout->admin_notes }} @endif
                        </p>
                    </div>

                    <div class="shrink-0">
                        @if ($payout->status->value === 'requested')
                            <div class="flex items-center gap-2">
                                <form method="POST" action="{{ route('admin.marketplace.payouts.paid', $payout) }}"
                                      onsubmit="return confirm('Mark this payout as paid? Confirm you have transferred the funds.')">
                                    @csrf
                                    <button type="submit" class="btn-primary py-1.5 text-sm">Mark paid</button>
                                </form>
                                <form method="POST" action="{{ route('admin.marketplace.payouts.reject', $payout) }}"
                                      onsubmit="return confirm('Reject this payout? The amount returns to the vendor balance.')">
                                    @csrf
                                    <button type="submit" class="text-sm font-medium text-rose-600 hover:text-rose-700">Reject</button>
                                </form>
                            </div>
                        @else
                            @php($cls = $payout->status->value === 'paid' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-600')
                            <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $cls }}">{{ $payout->status->label() }}</span>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <p class="py-6 text-center text-sm text-slate-400">No payouts here.</p>
        @endforelse

        <div class="mt-4">{{ $payouts->links() }}</div>
    </div>
</x-layouts.admin>
