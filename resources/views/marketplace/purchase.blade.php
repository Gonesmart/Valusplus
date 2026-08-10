<x-layouts.dashboard title="Order details">
    <a href="{{ route('marketplace.purchases.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-pine">
        <x-icon.chevron-down class="h-4 w-4 rotate-90" /> Back to my purchases
    </a>

    <div class="mx-auto max-w-2xl space-y-6">
        <div class="card">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="truncate text-xl font-semibold text-slate-900">{{ $order->product?->name }}</h1>
                    <p class="text-sm text-slate-500">Sold by {{ $order->product?->vendor?->display_name }} · {{ $order->created_at->format('M j, Y g:ia') }}</p>
                </div>
                <span class="shrink-0 rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600">₦{{ number_format((float) $order->amount_ngn, 2) }}</span>
            </div>
        </div>

        @if (! empty($credentials))
            <div class="card ring-1 ring-emerald-200">
                <div class="flex items-center gap-2">
                    <x-icon.check-circle class="h-4 w-4 shrink-0 text-emerald-500" />
                    <p class="text-sm font-semibold text-slate-900">Your account details</p>
                </div>
                <p class="mt-1 text-xs text-slate-500">Only you can see these. Keep them safe, treat them like a password.</p>

                <div id="cred-hidden" class="mt-4">
                    <button type="button" class="btn-primary" onclick="document.getElementById('cred-hidden').classList.add('hidden');document.getElementById('cred-shown').classList.remove('hidden')">Reveal credentials</button>
                </div>

                <div id="cred-shown" class="mt-4 hidden space-y-3">
                    @foreach ($credentials as $label => $value)
                        <div>
                            <p class="text-xs text-slate-400">{{ $label }}</p>
                            <div class="mt-0.5 flex items-center gap-2">
                                <code class="min-w-0 flex-1 truncate rounded-[var(--radius-control)] bg-pine px-3 py-2 font-mono text-sm text-cream" data-cred>{{ $value }}</code>
                                <button type="button" class="shrink-0 rounded-md bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600 transition hover:bg-slate-200"
                                        onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent).then(()=>{this.textContent='Copied';})">Copy</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            @php($until = $order->protection_until ? ' until '.$order->protection_until->format('M j, g:ia') : '')
            <div class="flex items-start gap-2 rounded-[var(--radius-control)] bg-slate-50 px-4 py-3 text-xs text-slate-500">
                <x-icon.shield-check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                <span>Covered by 48-hour buyer protection{{ $until }}. If something is wrong with this order, contact support to open a dispute.</span>
            </div>
        @elseif ($order->status->value === 'refunded')
            <div class="card">
                <p class="text-sm text-slate-600">This order was refunded and the account details are no longer available.</p>
            </div>
        @else
            <div class="card">
                <p class="text-sm text-slate-600">Account details are not available for this order.</p>
            </div>
        @endif
    </div>
</x-layouts.dashboard>
