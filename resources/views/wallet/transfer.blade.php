@php
    $meta = $deposit->meta ?? [];
    $total = $meta['total_ngn'] ?? $deposit->amount_ngn;
@endphp
<x-layouts.dashboard title="Complete your transfer">
    <div class="mx-auto max-w-lg">
        <a href="{{ route('wallet.index') }}" class="mb-4 inline-block text-sm text-slate-500 hover:text-slate-700">&larr; Back to Wallet</a>

        <div class="card" data-transfer-poll="{{ route('wallet.transfer.status', $deposit) }}"
             data-done-url="{{ route('wallet.index') }}">
            <div class="text-center">
                <p class="text-sm text-slate-500">Transfer exactly</p>
                <p class="mt-1 text-3xl font-bold text-slate-900">{{ \App\Support\Money::depositAmount($total, $deposit->amount_usd) }}</p>
                <p class="mt-1 text-xs text-slate-400">
                    Credits {{ \App\Support\Money::depositAmount($deposit->amount_ngn, $deposit->amount_usd) }} to your wallet
                    @if ((float) $deposit->fee_ngn > 0)
                        · includes {{ \App\Support\Money::ngn((float) $deposit->fee_ngn) }} fee
                    @endif
                </p>
            </div>

            <div class="mt-6 space-y-3 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 p-4">
                <div class="flex items-center justify-between gap-4">
                    <span class="text-sm text-slate-500">Bank</span>
                    <span class="text-sm font-semibold text-slate-800">{{ $meta['bank_name'] ?? ', ' }}</span>
                </div>
                <div class="flex items-center justify-between gap-4">
                    <span class="text-sm text-slate-500">Account number</span>
                    <x-copyable :value="$meta['account_number'] ?? ''" label="Copy account number"
                                text-class="text-base font-bold text-slate-900" />
                </div>
                <div class="flex items-center justify-between gap-4">
                    <span class="text-sm text-slate-500">Account name</span>
                    <span class="text-sm font-semibold text-slate-800">{{ $meta['account_name'] ?? ', ' }}</span>
                </div>
            </div>

            <!-- Live status -->
            <div class="mt-6 flex items-center justify-center gap-2 rounded-[var(--radius-control)] px-4 py-3 text-sm text-slate-600" style="background-color: var(--zone-accent-soft);">
                <span class="h-2 w-2 animate-pulse rounded-full" style="background-color: var(--zone-accent);"></span>
                <span data-transfer-status-label>Waiting for your transfer…</span>
            </div>

            <div class="mt-4 flex items-start gap-2 text-xs text-slate-500">
                <x-icon.shield-check class="h-4 w-4 shrink-0" style="color: var(--zone-accent);" />
                <span>Send the exact amount from your banking app to the account above. Your wallet is credited automatically once we confirm the transfer, usually within a minute. This account is for this payment only.</span>
            </div>
        </div>
    </div>
</x-layouts.dashboard>
