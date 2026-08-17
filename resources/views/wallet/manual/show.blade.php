@php
    $supportHref = $supportUrl ?: '#';
    $hasReceipt = $deposit->hasReceipt();
@endphp
<x-layouts.dashboard title="Complete your transfer">
    <div class="mx-auto max-w-lg space-y-6">
        <a href="{{ route('wallet.index') }}" class="inline-block text-sm text-slate-500 hover:text-slate-700">&larr; Back to Wallet</a>

        <!-- Amount + bank details -->
        <div class="card">
            <div class="text-center">
                <p class="text-sm text-slate-500">Transfer exactly</p>
                <p class="mt-1 text-3xl font-bold text-slate-900">{{ \App\Support\Money::depositAmount($deposit->amount_ngn, $deposit->amount_usd) }}</p>
            </div>

            <div class="mt-6 space-y-3 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 p-4">
                <div class="flex items-center justify-between gap-4">
                    <span class="text-sm text-slate-500">Bank</span>
                    <span class="text-sm font-semibold text-slate-800">{{ $bankName ?: '—' }}</span>
                </div>
                <div class="flex items-center justify-between gap-4">
                    <span class="text-sm text-slate-500">Account number</span>
                    <x-copyable :value="$accountNumber" label="Copy account number"
                                text-class="text-base font-bold text-slate-900" />
                </div>
                <div class="flex items-center justify-between gap-4">
                    <span class="text-sm text-slate-500">Account name</span>
                    <span class="text-sm font-semibold text-slate-800">{{ $accountName ?: '—' }}</span>
                </div>
                <div class="flex items-center justify-between gap-4 border-t border-slate-200/70 pt-3">
                    <span class="text-sm text-slate-500">Reference</span>
                    <x-copyable :value="$deposit->gateway_reference" label="Copy reference"
                                text-class="font-mono text-xs font-semibold text-slate-700" />
                </div>
            </div>

            @if ($instructions)
                <p class="mt-4 text-sm text-slate-600">{{ $instructions }}</p>
            @endif

            <div class="mt-4 flex items-start gap-2 text-xs text-slate-500">
                <x-icon.shield-check class="h-4 w-4 shrink-0" style="color: var(--zone-accent);" />
                <span>Send the exact amount from your banking app to the account above, then upload your receipt below. Your wallet is credited once we confirm your transfer.</span>
            </div>
        </div>

        <!-- Step 1: upload receipt -->
        <div class="card">
            <div class="flex items-center gap-2">
                <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold text-white" style="background-color: var(--zone-primary);">1</span>
                <h2 class="text-base font-semibold text-slate-900">Upload your payment receipt</h2>
                @if ($hasReceipt)
                    <span class="ml-auto inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                        <x-icon.check class="h-3.5 w-3.5" /> Uploaded
                    </span>
                @endif
            </div>

            <form method="POST" action="{{ route('wallet.manual.receipt.upload', $deposit) }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                @csrf
                <input type="file" name="receipt" accept="image/png,image/jpeg,image/webp" required
                       class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-[var(--radius-control)] file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-slate-700 hover:file:bg-slate-200">
                <p class="text-xs text-slate-400">Screenshot of your transfer confirmation. PNG, JPG or WEBP, up to 5MB.</p>
                @error('receipt') <p class="field-error">{{ $message }}</p> @enderror

                <button type="submit" class="btn-secondary w-full">
                    {{ $hasReceipt ? 'Replace receipt' : 'Upload receipt' }}
                </button>
            </form>

            @if ($hasReceipt)
                <a href="{{ route('wallet.manual.receipt', $deposit) }}" target="_blank" rel="noopener"
                   class="mt-2 inline-flex text-xs font-medium underline" style="color: var(--zone-primary);">View uploaded receipt</a>
            @endif
        </div>

        <!-- Step 2: chat support -->
        <div class="card">
            <div class="flex items-center gap-2">
                <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold text-white" style="background-color: var(--zone-primary);">2</span>
                <h2 class="text-base font-semibold text-slate-900">Send it to support</h2>
            </div>

            @if ($hasReceipt)
                <p class="mt-2 text-sm text-slate-600">Tap below to chat support with your receipt. We'll confirm your transfer and credit your wallet.</p>
                <a href="{{ $supportHref }}" target="_blank" rel="noopener"
                   class="mt-4 flex w-full items-center justify-center gap-2 rounded-[var(--radius-control)] bg-emerald-600 px-4 py-3 font-semibold text-white transition-transform hover:-translate-y-0.5 hover:bg-emerald-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 active:translate-y-0">
                    <x-icon.telegram class="h-5 w-5" />
                    Chat support
                </a>
            @else
                <p class="mt-2 text-sm text-slate-600">Upload your receipt above first, then the chat support button will appear here.</p>
                <button type="button" disabled
                        class="mt-4 flex w-full cursor-not-allowed items-center justify-center gap-2 rounded-[var(--radius-control)] bg-slate-200 px-4 py-3 font-semibold text-slate-400">
                    <x-icon.telegram class="h-5 w-5" />
                    Chat support
                </button>
            @endif
        </div>

        <div class="flex items-center justify-center gap-2 rounded-[var(--radius-control)] px-4 py-3 text-sm text-slate-600" style="background-color: var(--zone-accent-soft);">
            <span class="h-2 w-2 animate-pulse rounded-full" style="background-color: var(--zone-accent);"></span>
            <span>Awaiting confirmation. This deposit stays pending until an admin approves it.</span>
        </div>
    </div>
</x-layouts.dashboard>
