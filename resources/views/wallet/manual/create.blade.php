<x-layouts.dashboard title="Bank Transfer">
    <div class="mx-auto max-w-xl space-y-6">
        <a href="{{ route('wallet.index') }}" class="inline-flex text-sm text-slate-500 hover:text-slate-700">&larr; Back to Wallet</a>

        <div class="card">
            <h2 class="text-lg font-semibold text-slate-900">Fund by bank transfer</h2>
            <p class="mt-1 text-sm text-slate-500">Enter the amount you want to add. You'll see the account to transfer to on the next step, then upload your receipt.</p>

            <form method="POST" action="{{ route('wallet.manual.store') }}" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label for="amount_ngn" class="field-label">Amount (₦)</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400">₦</span>
                        <input id="amount_ngn" type="number" name="amount_ngn" min="100" step="50"
                               value="{{ old('amount_ngn', 5000) }}" required
                               class="field-input pl-8" data-deposit-amount>
                    </div>
                    @error('amount_ngn')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-wrap gap-2">
                    @foreach ([2000, 5000, 10000, 20000] as $preset)
                        <button type="button" class="btn-secondary px-3 py-1.5 text-xs" data-preset-amount="{{ $preset }}">₦{{ number_format($preset) }}</button>
                    @endforeach
                </div>

                <button type="submit" class="btn-primary w-full">
                    <x-icon.money-bill class="h-4 w-4" />
                    Continue
                </button>

                <p class="text-center text-xs text-slate-400">
                    Your wallet is credited after we confirm your transfer. This usually takes a few minutes once you send your receipt to support.
                </p>
            </form>
        </div>
    </div>
</x-layouts.dashboard>
