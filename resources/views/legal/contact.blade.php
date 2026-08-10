@php
    $app = config('app.name');
    $tg = config('support.telegram');
    $community = config('support.community');
    $email = 'admin@valusplus.online';
@endphp

<x-layouts.marketing
    title="Contact us"
    heading="Contact us"
    :subtitle="'Questions, help with an order, or an abuse report? Here is how to reach the '.$app.' team.'">

    <div class="not-prose grid grid-cols-1 gap-4 sm:grid-cols-2">
        {{-- Telegram support (fastest) --}}
        <a href="{{ $tg ?: '#' }}" @if($tg) target="_blank" rel="noopener noreferrer" @endif
           class="group flex flex-col rounded-2xl border border-pine/10 bg-cream/40 p-5 transition hover:border-gold/40 hover:bg-white">
            <span class="grid h-11 w-11 place-items-center rounded-xl bg-pine text-gold">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="currentColor"><path d="M21.9 4.3 3.5 11.4c-1 .4-1 1 .1 1.3l4.5 1.4 1.7 5.3c.2.6.5.7 1 .3l2.5-1.9 4.5 3.3c.8.5 1.4.2 1.6-.8l3-14.1c.3-1.2-.5-1.7-1.1-1.2Z"/></svg>
            </span>
            <h2 class="mt-4 font-700 text-pine">Telegram support</h2>
            <p class="mt-1 text-sm text-muted">The fastest way to reach us. Best for order help and account questions.</p>
            <span class="mt-3 inline-flex items-center gap-1.5 text-sm font-600 text-gold-deep">
                {{ $tg ? 'Message support' : 'Coming soon' }}
                @if($tg)<svg class="h-4 w-4 transition-transform group-hover:translate-x-0.5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 10h9M10 5l5 5-5 5" stroke-linecap="round" stroke-linejoin="round"/></svg>@endif
            </span>
        </a>

        {{-- Community --}}
        <a href="{{ $community ?: '#' }}" @if($community) target="_blank" rel="noopener noreferrer" @endif
           class="group flex flex-col rounded-2xl border border-pine/10 bg-cream/40 p-5 transition hover:border-gold/40 hover:bg-white">
            <span class="grid h-11 w-11 place-items-center rounded-xl bg-pine text-gold">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M17 20v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2M10 6a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm11 14v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <h2 class="mt-4 font-700 text-pine">Community</h2>
            <p class="mt-1 text-sm text-muted">Join the channel for updates on new services, prices, and announcements.</p>
            <span class="mt-3 inline-flex items-center gap-1.5 text-sm font-600 text-gold-deep">
                {{ $community ? 'Join the community' : 'Coming soon' }}
                @if($community)<svg class="h-4 w-4 transition-transform group-hover:translate-x-0.5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 10h9M10 5l5 5-5 5" stroke-linecap="round" stroke-linejoin="round"/></svg>@endif
            </span>
        </a>

        {{-- Email --}}
        <a href="mailto:{{ $email }}"
           class="group flex flex-col rounded-2xl border border-pine/10 bg-cream/40 p-5 transition hover:border-gold/40 hover:bg-white">
            <span class="grid h-11 w-11 place-items-center rounded-xl bg-pine text-gold">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <h2 class="mt-4 font-700 text-pine">Email</h2>
            <p class="mt-1 text-sm text-muted">Prefer email? Write to us and we will get back to you.</p>
            <span class="mt-3 inline-flex items-center gap-1.5 text-sm font-600 text-gold-deep break-all">{{ $email }}</span>
        </a>

        {{-- Report abuse --}}
        <a href="{{ route('policy') }}"
           class="group flex flex-col rounded-2xl border border-pine/10 bg-cream/40 p-5 transition hover:border-gold/40 hover:bg-white">
            <span class="grid h-11 w-11 place-items-center rounded-xl bg-pine text-gold">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3l7 3v5c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3Z" stroke-linejoin="round"/><path d="M12 8v4m0 3h.01" stroke-linecap="round"/></svg>
            </span>
            <h2 class="mt-4 font-700 text-pine">Report abuse</h2>
            <p class="mt-1 text-sm text-muted">If a number was used against you or your platform, tell us and we will act.</p>
            <span class="mt-3 inline-flex items-center gap-1.5 text-sm font-600 text-gold-deep">Read the Anti-Fraud Policy</span>
        </a>
    </div>

    <p class="mt-8 text-center text-sm text-muted">We aim to respond to support messages quickly, usually within a few hours during working times.</p>
</x-layouts.marketing>
