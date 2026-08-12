<x-layouts.dashboard title="{{ $plan->name }}">
    <a href="{{ route('esim.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-pine">
        <x-icon.chevron-down class="h-4 w-4 rotate-90" /> Back to eSIMs
    </a>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="card">
                <div class="flex items-center gap-3">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-pine/10 text-pine">
                        <x-icon.globe class="h-6 w-6" />
                    </span>
                    <div class="min-w-0">
                        <h1 class="text-xl font-semibold text-slate-900 break-words">{{ $plan->displayName() }}</h1>
                        <p class="text-sm text-slate-500 break-words">{{ $plan->name }}</p>
                    </div>
                </div>

                <dl class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div class="rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                        <dt class="text-xs text-slate-400">Data</dt>
                        <dd class="text-base font-semibold text-slate-900">{{ $plan->dataLabel() }}</dd>
                    </div>
                    <div class="rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                        <dt class="text-xs text-slate-400">Validity</dt>
                        <dd class="text-base font-semibold text-slate-900">{{ $plan->durationLabel() }}</dd>
                    </div>
                    <div class="rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                        <dt class="text-xs text-slate-400">Network</dt>
                        <dd class="text-base font-semibold text-slate-900">{{ $plan->speed ?? '4G/5G' }}</dd>
                    </div>
                </dl>

                @if ($plan->description)
                    <p class="mt-4 text-sm leading-relaxed text-slate-600">{{ $plan->description }}</p>
                @endif

                <ul class="mt-4 space-y-1.5 text-sm text-slate-600">
                    <li class="flex items-center gap-2"><x-icon.check-circle class="h-4 w-4 text-emerald-500" /> Delivered instantly by QR code</li>
                    <li class="flex items-center gap-2"><x-icon.check-circle class="h-4 w-4 text-emerald-500" /> Keep your existing SIM and number</li>
                    @if ($plan->supports_topup)
                        <li class="flex items-center gap-2"><x-icon.check-circle class="h-4 w-4 text-emerald-500" /> Top up more data anytime</li>
                    @endif
                </ul>
            </div>
        </div>

        <div class="lg:col-span-1">
            <div class="accent-card sticky top-20">
                <p class="text-sm text-slate-500">Price</p>
                <p class="mt-1 text-3xl font-bold text-pine">{{ \App\Support\Money::ngnFromUsd((float) $plan->customer_price) }}</p>
                <p class="mt-1 text-xs text-slate-400">Charged from your wallet balance.</p>

                <form method="POST" action="{{ route('esim.buy', $plan) }}" class="mt-5">
                    @csrf
                    <button type="submit" class="btn-primary w-full justify-center">Buy eSIM</button>
                </form>

                <p class="mt-3 text-center text-xs text-slate-400">
                    Balance: {{ \App\Support\Money::ngnFromUsd((float) auth()->user()->balance) }}
                </p>
            </div>
        </div>
    </div>
</x-layouts.dashboard>
