<x-layouts.dashboard title="eSIM details">
    <a href="{{ route('esim.orders.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-pine">
        <x-icon.chevron-down class="h-4 w-4 rotate-90" /> Back to My eSIMs
    </a>

    @php($provisioning = in_array($order->status, [\App\Enums\EsimOrderStatus::Pending, \App\Enums\EsimOrderStatus::Provisioning], true))
    @php($failed = in_array($order->status, [\App\Enums\EsimOrderStatus::Failed, \App\Enums\EsimOrderStatus::Refunded, \App\Enums\EsimOrderStatus::Cancelled], true))

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-6">
            <div class="card">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="truncate text-xl font-semibold text-slate-900">{{ $order->plan?->country_name ?? $order->plan?->region ?? $order->plan?->name }}</h1>
                        <p class="text-sm text-slate-500">{{ $order->plan?->name }}</p>
                    </div>
                    <span class="shrink-0 rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600">{{ $order->status->customerLabel() }}</span>
                </div>

                @if ($provisioning)
                    <div id="provisioning" class="mt-6 flex flex-col items-center gap-3 rounded-[var(--radius-control)] bg-amber-50 px-4 py-8 text-center ring-1 ring-inset ring-amber-200">
                        <span class="h-8 w-8 animate-spin rounded-full border-2 border-amber-300 border-t-amber-600"></span>
                        <p class="text-sm font-medium text-amber-800">Provisioning your eSIM…</p>
                        <p class="text-xs text-amber-600">This usually takes under a minute. This page updates automatically.</p>
                    </div>
                @elseif ($failed)
                    <div class="mt-6 rounded-[var(--radius-control)] bg-rose-50 px-4 py-4 text-sm text-rose-700 ring-1 ring-inset ring-rose-200">
                        This eSIM could not be provided and your wallet was refunded in full.
                    </div>
                @elseif ($profile)
                    <div class="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-2">
                        <div class="flex flex-col items-center">
                            @if ($profile->qr_code_url)
                                <img src="{{ $profile->qr_code_url }}" alt="eSIM QR code" class="h-44 w-44 rounded-lg bg-white ring-1 ring-slate-200" />
                            @endif
                            <p class="mt-2 text-xs text-slate-400">Scan in Settings → Add eSIM</p>
                        </div>
                        <div class="space-y-3 text-sm">
                            @if ($profile->smdp_address)
                                <div>
                                    <p class="text-xs text-slate-400">SM-DP+ Address</p>
                                    <p class="break-all font-mono text-xs text-slate-700">{{ $profile->smdp_address }}</p>
                                </div>
                            @endif
                            @if ($profile->activation_code)
                                <div>
                                    <p class="text-xs text-slate-400">Activation code</p>
                                    <p class="break-all font-mono text-xs text-slate-700">{{ $profile->activation_code }}</p>
                                </div>
                            @endif
                            @if ($profile->iccid)
                                <div>
                                    <p class="text-xs text-slate-400">ICCID</p>
                                    <p class="break-all font-mono text-xs text-slate-700">{{ $profile->iccid }}</p>
                                </div>
                            @endif
                        </div>
                    </div>

                    @if ($profile->usedPercent() !== null)
                        <div class="mt-6">
                            <div class="flex items-center justify-between text-xs text-slate-500">
                                <span>Data used</span>
                                <span>{{ $profile->usedPercent() }}%</span>
                            </div>
                            <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100">
                                <div class="h-full rounded-full bg-pine" style="width: {{ $profile->usedPercent() }}%"></div>
                            </div>
                        </div>
                    @endif
                @endif
            </div>

            @if (! $provisioning && ! $failed && $topupPlans->isNotEmpty())
                <div class="card">
                    <h2 class="text-base font-semibold text-slate-900">Top up more data</h2>
                    <p class="mt-1 text-sm text-slate-500">Add another plan to this eSIM.</p>
                    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach ($topupPlans as $tp)
                            <form method="POST" action="{{ route('esim.orders.topup', [$order, $tp]) }}"
                                  class="flex items-center justify-between gap-2 rounded-[var(--radius-control)] border border-slate-200 px-3 py-2.5">
                                @csrf
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-medium text-slate-800">{{ $tp->dataLabel() }} · {{ $tp->durationLabel() }}</span>
                                    <span class="block text-xs text-slate-400">{{ \App\Support\Money::ngnFromUsd((float) $tp->customer_price) }}</span>
                                </span>
                                <button type="submit" class="btn-secondary shrink-0">Top up</button>
                            </form>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div class="lg:col-span-1 space-y-4">
            <div class="card text-sm">
                <div class="flex justify-between py-1"><span class="text-slate-400">Order</span><span class="font-medium text-slate-700">#{{ $order->id }}</span></div>
                <div class="flex justify-between py-1"><span class="text-slate-400">Paid</span><span class="font-medium text-slate-700">{{ \App\Support\Money::ngnFromUsd((float) $order->amount_paid) }}</span></div>
                <div class="flex justify-between py-1"><span class="text-slate-400">Date</span><span class="font-medium text-slate-700">{{ $order->created_at->format('M j, Y') }}</span></div>
                @if ($profile?->expires_at)
                    <div class="flex justify-between py-1"><span class="text-slate-400">Expires</span><span class="font-medium text-slate-700">{{ $profile->expires_at->format('M j, Y') }}</span></div>
                @endif
            </div>

            @if ($provisioning)
                <form method="POST" action="{{ route('esim.orders.cancel', $order) }}"
                      onsubmit="return confirm('Cancel this eSIM order and refund your wallet?')">
                    @csrf
                    <button type="submit" class="btn-secondary w-full justify-center text-rose-600">Cancel &amp; refund</button>
                </form>
            @endif
        </div>
    </div>

    @if ($provisioning)
        <script>
            (function () {
                const url = @json(route('esim.orders.status', $order));
                const poll = setInterval(async () => {
                    try {
                        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                        if (!res.ok) return;
                        const data = await res.json();
                        if (data.ready || (data.status !== 'provisioning' && data.status !== 'pending')) {
                            clearInterval(poll);
                            window.location.reload();
                        }
                    } catch (e) { /* transient, keep polling */ }
                }, 4000);
            })();
        </script>
    @endif
</x-layouts.dashboard>
