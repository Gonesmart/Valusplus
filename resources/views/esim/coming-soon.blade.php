<x-layouts.dashboard title="eSIM — Coming soon">
    <div class="mx-auto max-w-lg">
        <div class="card flex flex-col items-center px-6 py-14 text-center">
            <span class="mb-5 flex h-16 w-16 items-center justify-center rounded-[var(--radius-card)] bg-pine/10 text-pine">
                <x-icon.globe class="h-8 w-8" />
            </span>
            <span class="mb-3 inline-flex items-center gap-2 rounded-full bg-gold/15 px-3 py-1 text-xs font-semibold text-gold-deep ring-1 ring-inset ring-gold/25">
                <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-gold"></span> Coming soon
            </span>
            <h1 class="text-xl font-bold text-slate-900">Travel eSIMs are almost here</h1>
            <p class="mt-2 max-w-sm text-sm leading-relaxed text-slate-500">
                We're finishing our eSIM data plans, instant activation by QR, no physical SIM. Check back shortly.
                In the meantime, you can still buy verification numbers.
            </p>
            <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                <a href="{{ route('dashboard') }}" class="btn-primary">Buy a Number</a>
                @if (config('support.community'))
                    <a href="{{ config('support.community') }}" target="_blank" rel="noopener noreferrer" class="btn-secondary">Join the community</a>
                @endif
            </div>
        </div>
    </div>
</x-layouts.dashboard>
