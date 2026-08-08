<x-layouts.dashboard title="Pay with crypto">
    <div class="mx-auto max-w-lg">
        <a href="{{ route('wallet.index') }}" class="mb-4 inline-block text-sm text-slate-500 hover:text-slate-700">&larr; Back to Wallet</a>

        <div class="card">
            <h1 class="text-lg font-semibold text-slate-900">Pay with crypto</h1>
            <p class="mt-1 text-sm text-slate-500">Choose a coin and network to fund your wallet.</p>

            <form method="POST" action="{{ route('wallet.crypto.coin.select') }}" class="mt-5 space-y-2">
                @csrf
                @foreach ($coins as $ticker => $coin)
                    {{--
                        The network (right, bold, accent pill) is the primary
                        visual — not the label (left, plain). The four USDT
                        rows share a label and differ only by network, so the
                        network must be what a scanning eye actually reads.
                    --}}
                    <button type="submit" name="currency" value="{{ $ticker }}"
                            class="flex w-full items-center justify-between gap-4 rounded-[var(--radius-control)] border border-slate-200 px-4 py-3 text-left transition hover:border-slate-300 hover:bg-slate-50">
                        <span class="text-sm font-medium text-slate-500">{{ $coin['label'] }}</span>
                        <span class="rounded-full px-3 py-1 text-sm font-bold" style="background-color: var(--zone-accent-soft); color: var(--zone-accent);">
                            {{ $coin['network'] }}
                        </span>
                    </button>
                @endforeach
                @error('currency')
                    <p class="field-error">{{ $message }}</p>
                @enderror
            </form>
        </div>
    </div>
</x-layouts.dashboard>
