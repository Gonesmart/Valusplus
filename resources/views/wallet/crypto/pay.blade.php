<x-layouts.dashboard title="Pay with crypto">
    <div class="mx-auto max-w-lg">
        <a href="{{ route('wallet.index') }}" class="mb-4 inline-block text-sm text-slate-500 hover:text-slate-700">&larr; Back to Wallet</a>

        <div class="card"
             @if ($deposit->expiration_estimate_date)
                 data-crypto-countdown data-expires-at="{{ $deposit->expiration_estimate_date->toIso8601String() }}"
             @endif
        >
            {{--
                Safety control, not copy: this must be the first thing read,
                above the address, a wrong-network send is unrecoverable.
            --}}
            <div class="flex items-start gap-2 rounded-[var(--radius-control)] bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700 ring-1 ring-inset ring-rose-200">
                <x-icon.shield-check class="h-5 w-5 shrink-0" />
                <span>Send on the {{ $network }} network only. A payment sent on any other network cannot be recovered.</span>
            </div>

            <div class="mt-6 flex justify-center">
                <div class="inline-flex rounded-[var(--radius-control)] bg-white p-3 ring-1 ring-inset ring-slate-200">
                    {!! $qrSvg !!}
                </div>
            </div>

            <div class="mt-6 space-y-3 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 p-4">
                <div>
                    <p class="text-sm text-slate-500">Address ({{ $network }})</p>
                    <x-copyable :value="$deposit->pay_address" label="Copy address"
                                text-class="block break-all text-sm font-bold text-slate-900" />
                </div>
                <div>
                    <p class="text-sm text-slate-500">Amount to send</p>
                    <x-copyable :value="(string) $deposit->pay_amount" label="Copy amount"
                                text-class="text-base font-bold text-slate-900" />
                </div>
            </div>

            @if ($deposit->expiration_estimate_date)
                <div class="mt-6 flex items-center justify-center gap-2 rounded-[var(--radius-control)] px-4 py-3 text-sm text-slate-600" style="background-color: var(--zone-accent-soft);">
                    <x-icon.clock class="h-4 w-4" style="color: var(--zone-accent);" />
                    <span>Expires in <span data-countdown class="font-mono font-semibold">--:--</span></span>
                </div>
            @endif

            <div class="mt-4 flex items-start gap-2 text-xs text-slate-500">
                <x-icon.shield-check class="h-4 w-4 shrink-0" style="color: var(--zone-accent);" />
                <span>Your wallet is credited automatically once the payment confirms on the network. This can take a few minutes depending on network congestion.</span>
            </div>
        </div>
    </div>
</x-layouts.dashboard>
