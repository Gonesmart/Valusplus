<x-layouts.dashboard title="Fund Wallet">
    <div class="mx-auto max-w-xl space-y-6">
        <!-- Balance (the one dark card, front-end blue gradient) -->
        <div class="card flex items-center justify-between" style="background-color: var(--zone-accent); background-image: linear-gradient(180deg, rgba(255,255,255,0.28), rgba(255,255,255,0) 60%);">
            <div>
                <p class="text-sm font-medium text-white/70">Current balance</p>
                <p class="mt-1 text-2xl font-bold text-white">{{ \App\Support\Money::ngnFromUsd((float) auth()->user()->balance) }}</p>
            </div>
            <x-icon.wallet class="h-8 w-8 text-white/40" />
        </div>

        <!-- Deposit form -->
        <div class="card">
            <h2 class="text-lg font-semibold text-slate-900">Add funds</h2>
            <p class="mt-1 text-sm text-slate-500">Fund your wallet securely via TransactPay.</p>

            <form method="POST" action="{{ route('wallet.deposit') }}" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label for="amount_ngn" class="field-label">Amount (₦)</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400">₦</span>
                        <input id="amount_ngn" type="number" name="amount_ngn" min="500" step="50"
                               value="{{ old('amount_ngn', 5000) }}" required
                               class="field-input pl-8" data-deposit-amount>
                    </div>
                    @error('amount_ngn')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                </div>

                @unless (auth()->user()->phone)
                    <div>
                        <label for="phone" class="field-label">Phone number</label>
                        <input id="phone" type="tel" name="phone" autocomplete="tel"
                               value="{{ old('phone') }}"
                               placeholder="e.g. 08012345678" required class="field-input">
                        <p class="mt-1 text-xs text-slate-400">Required by our payment provider to process your payment. We'll remember it next time.</p>
                        @error('phone')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </div>
                @endunless

                <div class="flex flex-wrap gap-2">
                    @foreach ([2000, 5000, 10000, 20000] as $preset)
                        <button type="button" class="btn-secondary px-3 py-1.5 text-xs" data-preset-amount="{{ $preset }}">₦{{ number_format($preset) }}</button>
                    @endforeach
                </div>

                <button type="submit" class="btn-primary w-full">
                    <x-icon.wallet class="h-4 w-4" />
                    Continue to payment
                </button>

                <p class="text-center text-xs text-slate-400">
                    You'll be taken to TransactPay to complete payment. Your wallet is credited automatically once we confirm it.
                </p>
            </form>

            @php
                $cryptoOn = config('services.nowpayments.crypto_deposits_enabled') === true;
                // Same gate the manual-deposits middleware uses, PLUS an account
                // number, so we never point a customer at an empty account.
                $manualOn = (bool) (int) \App\Models\Setting::get('manual_deposit_enabled', 0)
                    && \App\Models\Setting::get('manual_account_number', '') !== '';
            @endphp

            @if ($cryptoOn || $manualOn)
                <div class="mt-5 space-y-3 border-t border-slate-100 pt-5">
                    <p class="text-center text-xs font-medium uppercase tracking-wide text-slate-400">Or pay another way</p>
                    @if ($manualOn)
                        <a href="{{ route('wallet.manual.create') }}" class="btn-secondary w-full">
                            <x-icon.money-bill class="h-4 w-4" />
                            Pay by bank transfer
                        </a>
                    @endif
                    @if ($cryptoOn)
                        <a href="{{ route('wallet.crypto.coin') }}" class="btn-accent w-full">
                            Pay with crypto
                        </a>
                    @endif
                </div>
            @endif
        </div>

        <a href="{{ route('dashboard') }}" class="inline-flex text-sm text-slate-500 hover:text-slate-700">&larr; Back to Buy a Number</a>
    </div>
</x-layouts.dashboard>
