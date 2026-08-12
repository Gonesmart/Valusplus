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
            @php($canDispute = $order->status->value === 'held' && $order->protection_until && $order->protection_until->isFuture())
            <div class="flex items-start gap-2 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3 text-xs text-slate-500">
                <x-icon.shield-check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                <span>Covered by 48-hour buyer protection{{ $until }}. If something is wrong with this order, open a dispute below and our team will review it.</span>
            </div>

            @if ($order->status->value === 'disputed')
                <div class="flex items-start gap-2 rounded-[var(--radius-control)] bg-amber-50 px-4 py-3 text-xs text-amber-700">
                    <x-icon.clock class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>A dispute is open on this order. Our team is reviewing it and will be in touch.</span>
                </div>
            @elseif ($canDispute)
                <details class="card">
                    <summary class="cursor-pointer text-sm font-medium text-slate-700">Report a problem with this order</summary>
                    <form method="POST" action="{{ route('marketplace.purchases.dispute', $order) }}" class="mt-3 space-y-3">
                        @csrf
                        <textarea name="reason" rows="3" minlength="10" maxlength="1000" required class="field-input"
                                  placeholder="Tell us what is wrong, for example the account does not log in.">{{ old('reason') }}</textarea>
                        @error('reason')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                        <button type="submit" class="rounded-[var(--radius-control)] border border-rose-200 px-3 py-1.5 text-sm font-medium text-rose-600 transition hover:bg-rose-50">Open dispute</button>
                    </form>
                </details>
            @endif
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
