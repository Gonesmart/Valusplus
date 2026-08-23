@php
    use App\Enums\OrderStatus;
@endphp
<x-layouts.dashboard title="Order Details">
    <div class="mx-auto max-w-xl">
        <a href="{{ route('dashboard') }}" class="mb-4 inline-block text-sm text-slate-500 hover:text-slate-700">&larr; Back to Buy a Number</a>

        <div
            class="card"
            @if ($order->status === OrderStatus::Pending)
                data-order-poll="{{ route('orders.status', $order) }}"
                data-expires-at="{{ $order->expires_at->toIso8601String() }}"
            @endif
        >
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="text-sm text-slate-500">{{ $order->service->name }} &middot; {{ $order->country->name }}</p>
                    <x-copyable :value="$order->phone_number" label="Copy number"
                                text-class="text-xl font-bold text-slate-900" />
                    <p class="mt-1 text-xs text-slate-400">Paste this number into the app you're verifying.</p>
                </div>
                <x-order-status-badge :status="$order->status" />
            </div>

            @if ($order->status === OrderStatus::Pending)
                <div class="mt-6 flex items-center justify-between rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                    <div class="flex items-center gap-2 text-sm text-slate-600">
                        <span class="h-2 w-2 animate-pulse rounded-full" style="background-color: var(--zone-primary);"></span>
                        Waiting for your verification code…
                    </div>
                    <div class="flex items-center gap-1.5 font-mono text-sm font-semibold text-slate-700">
                        <x-icon.clock class="h-4 w-4 text-slate-400" />
                        <span data-countdown>--:--</span>
                    </div>
                </div>

                @if ($canCancel)
                    <form method="POST" action="{{ route('orders.cancel', $order) }}" class="mt-4">
                        @csrf
                        <button type="submit" class="btn-secondary w-full justify-center">Cancel this order</button>
                    </form>
                    <p class="mt-2 text-center text-xs text-slate-400">No code arrived? Cancel to get a full refund.</p>
                @elseif ($cancelAvailableAt)
                    {{-- Not yet 5 minutes: show the button disabled with a live
                         countdown; the inline script enables it at the mark, so
                         the option appears without a page refresh. The server
                         still enforces the 5-minute rule on submit. --}}
                    <form method="POST" action="{{ route('orders.cancel', $order) }}" class="mt-4"
                          data-cancel-form data-cancel-at="{{ $cancelAvailableAt->toIso8601String() }}">
                        @csrf
                        <button type="submit" data-cancel-btn disabled
                                class="btn-secondary w-full justify-center opacity-60 cursor-not-allowed">
                            <span data-cancel-label>Cancel available in 5:00</span>
                        </button>
                    </form>
                    <p class="mt-2 text-center text-xs text-slate-400">If no code arrives, you can cancel for a full refund after 5 minutes.</p>
                @endif
            @elseif ($order->status === OrderStatus::Completed)
                <div class="mt-6 rounded-[var(--radius-control)] bg-emerald-50 p-4 ring-1 ring-inset ring-emerald-200">
                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Your code</p>
                    <x-copyable :value="$order->code" label="Copy code"
                                text-class="text-2xl font-bold tracking-widest text-emerald-800" />
                    @if ($order->full_code)
                        <p class="mt-2 text-sm text-emerald-700">{{ $order->full_code }}</p>
                    @endif
                </div>
            @else
                <div class="mt-6 rounded-[var(--radius-control)] bg-slate-100 p-4 ring-1 ring-inset ring-slate-200">
                    <p class="text-sm font-medium text-slate-700">
                        @if ($order->status === OrderStatus::Expired)
                            This number expired before a code arrived.
                        @elseif ($order->status === OrderStatus::Cancelled)
                            This order was cancelled.
                        @else
                            This order was refunded.
                        @endif
                    </p>
                    @if ($order->refund_processed)
                        <p class="mt-1 flex items-center gap-1.5 text-sm text-emerald-700">
                            <x-icon.check-circle class="h-4 w-4" />
                            Your wallet was automatically refunded in full.
                        </p>
                    @endif
                </div>
            @endif

            <div class="mt-6 flex items-start gap-2 rounded-[var(--radius-control)] px-3 py-2.5 text-xs text-slate-500" style="background-color: var(--zone-accent-soft);">
                <x-icon.shield-check class="h-4 w-4 shrink-0" style="color: var(--zone-accent);" />
                <span>Didn't receive your code? If this number expires without one arriving, you're refunded automatically, no action needed.</span>
            </div>
        </div>
    </div>

    <script>
      (function () {
        var form = document.querySelector('[data-cancel-form]');
        if (!form) return;
        var btn = form.querySelector('[data-cancel-btn]');
        var label = form.querySelector('[data-cancel-label]');
        var availableAt = new Date(form.dataset.cancelAt).getTime();

        function enable() {
          btn.disabled = false;
          btn.classList.remove('opacity-60', 'cursor-not-allowed');
          label.textContent = 'Cancel this order';
        }
        function tick() {
          var remaining = availableAt - Date.now();
          if (remaining <= 0) { enable(); clearInterval(timer); return; }
          var m = Math.floor(remaining / 60000);
          var s = Math.floor((remaining % 60000) / 1000);
          label.textContent = 'Cancel available in ' + m + ':' + String(s).padStart(2, '0');
        }
        tick();
        var timer = setInterval(tick, 1000);
      })();
    </script>
</x-layouts.dashboard>
