<x-layouts.dashboard title="Pay with crypto">
    <div class="mx-auto max-w-lg">
        <a href="{{ route('wallet.crypto.coin') }}" class="mb-4 inline-block text-sm text-slate-500 hover:text-slate-700">&larr; Back to coin selection</a>

        <div class="card">
            <h1 class="text-lg font-semibold text-slate-900">Pay with crypto</h1>
            <p class="mt-1 text-sm text-slate-500">
                {{ $coin['label'] }} &middot;
                <span class="font-semibold" style="color: var(--zone-accent);">{{ $coin['network'] }}</span>
            </p>

            @if ($floorError)
                <div class="mt-4 rounded-[var(--radius-control)] bg-rose-50 px-4 py-3 text-sm text-rose-700 ring-1 ring-inset ring-rose-200">
                    {{ $floorError }}
                </div>
            @endif

            <form method="POST" action="{{ route('wallet.crypto.amount.store', $ticker) }}" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label for="amount_usd" class="field-label">Amount (USD)</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400">$</span>
                        <input id="amount_usd" type="number" name="amount_usd" step="0.01"
                               value="{{ old('amount_usd') }}" required class="field-input pl-8">
                    </div>
                    @if ($floor !== null)
                        <p class="mt-1 text-xs text-slate-400">Minimum: ${{ number_format($floor, 2) }}</p>
                    @endif
                    @error('amount_usd')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit" class="btn-primary w-full">Continue</button>
            </form>
        </div>
    </div>
</x-layouts.dashboard>
