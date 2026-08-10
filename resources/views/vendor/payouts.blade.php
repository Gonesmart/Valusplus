<x-layouts.dashboard title="Payouts">
    <div class="mb-6 flex items-center gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
            <x-icon.money-bill class="h-5 w-5" />
        </span>
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Payouts</h1>
            <p class="text-sm text-slate-500">Withdraw your released earnings.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
        <div class="card">
            <p class="text-xs text-slate-400">Available to withdraw</p>
            <p class="mt-1 text-2xl font-bold text-emerald-600">₦{{ number_format($available, 2) }}</p>
            <p class="text-xs text-slate-400">Cleared earnings, minus anything already requested.</p>
        </div>
        <div class="card">
            <p class="text-xs text-slate-400">Pending (in buyer protection)</p>
            <p class="mt-1 text-2xl font-bold text-slate-900">₦{{ number_format($pending, 2) }}</p>
            <p class="text-xs text-slate-400">Becomes available once the 48-hour window clears.</p>
        </div>
    </div>

    <div class="mt-6 card">
        <p class="text-sm font-semibold text-slate-900">Request a payout</p>
        <p class="mt-1 text-xs text-slate-500">We settle by bank transfer. Give us the account to pay into.</p>

        <form method="POST" action="{{ route('vendor.payouts.store') }}" class="mt-4 space-y-4">
            @csrf
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-500" for="amount_ngn">Amount (₦)</label>
                <input id="amount_ngn" name="amount_ngn" type="number" step="0.01" min="1" max="{{ $available }}"
                       value="{{ old('amount_ngn') }}" class="field-input" placeholder="0.00" required>
                @error('amount_ngn')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-slate-500" for="destination">Bank details</label>
                <textarea id="destination" name="destination" rows="2" class="field-input"
                          placeholder="Bank name, account number, account name" required>{{ old('destination', $vendor->payout_details) }}</textarea>
                @if ($vendor->payout_details)
                    <p class="mt-1 text-xs text-slate-400">Prefilled from your <a href="{{ route('vendor.profile.edit') }}" class="text-pine underline">profile</a>.</p>
                @endif
                @error('destination')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn-primary" @disabled($available <= 0)>Request payout</button>
        </form>
    </div>

    <div class="mt-6 card">
        <p class="mb-3 text-sm font-semibold text-slate-900">Payout history</p>
        @if ($payouts->isEmpty())
            <p class="py-6 text-center text-sm text-slate-400">No payouts requested yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="data-table w-full">
                    <thead>
                        <tr><th>Requested</th><th>Amount</th><th>Status</th><th>Processed</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($payouts as $payout)
                            <tr>
                                <td class="text-xs text-slate-400">{{ $payout->created_at->format('M j, Y') }}</td>
                                <td class="text-sm font-medium text-slate-800">₦{{ number_format((float) $payout->amount_ngn, 2) }}</td>
                                <td>
                                    @php($cls = match ($payout->status->value) {
                                        'paid' => 'bg-emerald-100 text-emerald-700',
                                        'rejected' => 'bg-rose-100 text-rose-600',
                                        default => 'bg-amber-100 text-amber-700',
                                    })
                                    <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $cls }}">{{ $payout->status->label() }}</span>
                                </td>
                                <td class="text-xs text-slate-400">{{ $payout->processed_at?->format('M j, Y') ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $payouts->links() }}</div>
        @endif
    </div>
</x-layouts.dashboard>
