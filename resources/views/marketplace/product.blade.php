<x-layouts.dashboard title="{{ $product->name }}">
    <a href="{{ route('marketplace.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-pine">
        <x-icon.chevron-down class="h-4 w-4 rotate-90" /> Back to marketplace
    </a>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="card">
                @if ($product->image_path)
                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->image_path) }}" alt="{{ $product->name }}" class="mb-4 h-24 w-32 rounded-[var(--radius-control)] object-cover ring-1 ring-slate-200/60">
                @endif
                <p class="text-xs text-slate-400">{{ $product->category->name }}</p>
                <h1 class="mt-1 text-xl font-semibold text-slate-900">{{ $product->name }}</h1>

                <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-500">
                    <span class="inline-flex min-w-0 items-center gap-1.5">
                        <x-icon.shield-check class="h-4 w-4 shrink-0 text-emerald-500" />
                        <span class="truncate">Sold by <span class="font-medium text-slate-700">{{ $product->vendor->display_name }}</span></span>
                    </span>
                    <span class="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-600">Verified vendor</span>
                </div>
                @if ($product->vendor->bio)
                    <p class="mt-1 text-xs text-slate-400">{{ $product->vendor->bio }}</p>
                @endif

                <div class="prose-legal mt-4 text-sm leading-relaxed text-slate-600">{!! nl2br(e($product->description)) !!}</div>

                @if ($product->preview_link)
                    <a href="{{ $product->preview_link }}" target="_blank" rel="noopener noreferrer nofollow"
                       class="mt-4 inline-flex items-center gap-1.5 text-sm font-medium text-pine underline">
                        View sample / preview
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="h-4 w-4"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg>
                    </a>
                @endif

                @if ($product->terms)
                    <div class="mt-6 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                        <p class="text-xs font-semibold text-slate-500">Terms &amp; instructions</p>
                        <p class="mt-1 text-sm text-slate-600">{{ $product->terms }}</p>
                    </div>
                @endif
            </div>
        </div>

        <div class="lg:col-span-1">
            <div class="accent-card sticky top-20">
                <p class="text-sm text-slate-500">Price</p>
                <p class="mt-1 text-3xl font-bold text-pine">₦{{ number_format((float) $product->price_ngn, 2) }}</p>
                <p class="mt-1 text-xs {{ $availableCount > 0 ? 'text-emerald-600' : 'text-rose-600' }}">
                    {{ $availableCount > 0 ? $availableCount.' in stock' : 'Sold out' }}
                </p>

                @if ($availableCount > 0)
                    <form method="POST" action="{{ route('marketplace.buy', $product) }}" class="mt-5"
                          onsubmit="return confirm('Buy this for ₦{{ number_format((float) $product->price_ngn, 2) }}? It will be charged from your wallet.')">
                        @csrf
                        <button type="submit" class="btn-primary w-full justify-center">Buy now</button>
                    </form>
                @endif

                <div class="mt-4 flex items-start gap-2 text-xs text-slate-400">
                    <x-icon.shield-check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                    <span>48-hour buyer protection. Open a dispute if something is wrong with your order.</span>
                </div>
                <p class="mt-2 text-center text-xs text-slate-400">Balance: {{ \App\Support\Money::ngnFromUsd((float) auth()->user()->balance) }}</p>
            </div>
        </div>
    </div>
</x-layouts.dashboard>
