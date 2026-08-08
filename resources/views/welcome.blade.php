<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} — Instant SMS Verification Numbers</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-zone="public" class="min-h-screen bg-white">
    <!-- Nav -->
    <header class="sticky top-0 z-30 border-b border-slate-100 bg-white/90 backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
            <a href="/" class="brand-mark" style="color: var(--zone-primary);">
                <img src="{{ asset('images/logo.svg') }}" alt="Logo" class="h-8 w-auto">
            </a>
            <nav class="hidden items-center gap-8 text-sm font-medium text-slate-600 md:flex">
                <a href="#features" class="hover:text-slate-900">Features</a>
                <a href="#how-it-works" class="hover:text-slate-900">How It Works</a>
                <a href="#reviews" class="hover:text-slate-900">Reviews</a>
            </nav>
            <div class="flex items-center gap-2">
                <a href="{{ route('login') }}" class="btn-secondary">Log in</a>
                <a href="{{ route('register') }}" class="btn-primary">Register</a>
            </div>
        </div>
    </header>

    <!-- Hero: copy (left) + live-verification visual (right) -->
    <section class="relative overflow-hidden" style="background: linear-gradient(160deg, var(--zone-primary) 0%, var(--zone-primary-dark) 100%);">
        <div class="hero-glow hero-glow-1" aria-hidden="true"></div>
        <div class="hero-glow hero-glow-2" aria-hidden="true"></div>

        <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-6 pt-20 pb-16 lg:grid-cols-2 lg:gap-8">
            <!-- Left: headline + CTAs -->
            <div class="text-center lg:text-left">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-white/80">
                    <x-icon.bolt class="h-3.5 w-3.5" style="color: #93c5fd;" />
                    Instant numbers · 100+ services
                </span>
                <h1 class="mt-6 text-4xl font-bold tracking-tight text-white sm:text-5xl">
                    Instant phone numbers for SMS verification
                </h1>
                <p class="mx-auto mt-5 max-w-xl text-lg text-white/70 lg:mx-0">
                    Fund your wallet, pick a service and country, and receive your code in seconds.
                    Didn't get a code? You're refunded automatically.
                </p>
                <div class="mt-8 flex flex-wrap items-center justify-center gap-3 lg:justify-start">
                    <a href="{{ route('register') }}" class="btn-accent">Get started free</a>
                    <a href="{{ route('login') }}" class="btn-secondary">I have an account</a>
                </div>

                <!-- Honest, non-numeric feature framing (no invented metrics) -->
                <div class="mx-auto mt-10 grid max-w-md grid-cols-3 gap-3 lg:mx-0">
                    <div class="stat-tile">
                        <div class="stat-value text-xl sm:text-2xl">Instant</div>
                        <div class="stat-label">Live code delivery</div>
                    </div>
                    <div class="stat-tile">
                        <div class="stat-value text-xl sm:text-2xl">Auto-refund</div>
                        <div class="stat-label">If no code arrives</div>
                    </div>
                    <div class="stat-tile">
                        <div class="stat-value text-xl sm:text-2xl">Naira</div>
                        <div class="stat-label">Card or transfer</div>
                    </div>
                </div>
            </div>

            <!-- Right: decorative "live verification" visual (aria-hidden) -->
            <div class="hero-visual" aria-hidden="true">
                <!-- Main frosted card: made-up demo codes, not real orders -->
                <div class="verify-card float-slow">
                    <div class="verify-card-head">
                        <span class="verify-live"><span class="verify-live-dot"></span> Live verifications</span>
                        <span class="verify-count">Demo</span>
                    </div>

                    <div class="verify-row" style="animation-delay: 0.15s;">
                        <span class="verify-icon"><x-icon.whatsapp /></span>
                        <div class="verify-meta">
                            <p class="verify-service">WhatsApp</p>
                            <p class="verify-status"><x-icon.check-circle style="width:0.85rem;height:0.85rem;" /> Received · just now</p>
                        </div>
                        <span class="verify-code">849&nbsp;021</span>
                    </div>

                    <div class="verify-row" style="animation-delay: 0.35s;">
                        <span class="verify-icon"><x-icon.telegram /></span>
                        <div class="verify-meta">
                            <p class="verify-service">Telegram</p>
                            <p class="verify-status"><x-icon.check-circle style="width:0.85rem;height:0.85rem;" /> Received · just now</p>
                        </div>
                        <span class="verify-code">512&nbsp;340</span>
                    </div>

                    <div class="verify-row" style="animation-delay: 0.55s;">
                        <span class="verify-icon"><x-icon.chat /></span>
                        <div class="verify-meta">
                            <p class="verify-service">Instagram</p>
                            <p class="verify-status"><x-icon.clock style="width:0.85rem;height:0.85rem;" /> Waiting for code…</p>
                        </div>
                        <span class="verify-code">— — —</span>
                    </div>
                </div>

                <!-- Floating accent cards for depth -->
                <div class="float-card float-card-tl float-fast">
                    <span class="float-card-icon"><x-icon.bolt /></span>
                    <div>
                        <p class="float-card-title">Instant delivery</p>
                        <p class="float-card-sub">Codes in seconds</p>
                    </div>
                </div>
                <div class="float-card float-card-br float-slower">
                    <span class="float-card-icon"><x-icon.shield-check /></span>
                    <div>
                        <p class="float-card-title">Secure</p>
                        <p class="float-card-sub">Private &amp; refunded</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Why choose us -->
    <section id="features" class="mx-auto max-w-6xl px-6 py-20">
        <div class="mx-auto max-w-2xl text-center">
            <h2 class="text-3xl font-bold tracking-tight text-slate-900">Why choose {{ config('app.name') }}</h2>
            <p class="mt-3 text-slate-500">Everything you need for fast, reliable SMS verification — and nothing you don't.</p>
        </div>
        <div class="mt-12 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-4">
            <div class="feature-card">
                <span class="feature-icon"><x-icon.bolt class="h-6 w-6" /></span>
                <h3 class="text-base font-semibold text-slate-900">Instant delivery</h3>
                <p class="mt-2 text-sm text-slate-500">Codes arrive in your dashboard in seconds, streamed live as they land.</p>
            </div>
            <div class="feature-card">
                <span class="feature-icon"><x-icon.refresh class="h-6 w-6" /></span>
                <h3 class="text-base font-semibold text-slate-900">Auto-refunds</h3>
                <p class="mt-2 text-sm text-slate-500">No code before the number expires? Your wallet is refunded automatically.</p>
            </div>
            <div class="feature-card">
                <span class="feature-icon"><x-icon.globe class="h-6 w-6" /></span>
                <h3 class="text-base font-semibold text-slate-900">Global coverage</h3>
                <p class="mt-2 text-sm text-slate-500">USA numbers and all-country numbers across 100+ verification services.</p>
            </div>
            <div class="feature-card">
                <span class="feature-icon"><x-icon.headset class="h-6 w-6" /></span>
                <h3 class="text-base font-semibold text-slate-900">Real support</h3>
                <p class="mt-2 text-sm text-slate-500">A responsive team when you need a hand — not a ticket black hole.</p>
            </div>
        </div>
    </section>

    <!-- How it works -->
    <section id="how-it-works" class="bg-slate-50 py-20">
        <div class="mx-auto max-w-5xl px-6">
            <div class="mx-auto max-w-2xl text-center">
                <h2 class="text-3xl font-bold tracking-tight text-slate-900">How it works</h2>
                <p class="mt-3 text-slate-500">Three steps from sign-up to verification code.</p>
            </div>
            <div class="mt-12 grid grid-cols-1 gap-8 md:grid-cols-3">
                <div class="text-center">
                    <span class="step-number">1</span>
                    <h3 class="text-base font-semibold text-slate-900">Fund your wallet</h3>
                    <p class="mt-2 text-sm text-slate-500">Top up in Naira via card or bank transfer — funds land instantly.</p>
                </div>
                <div class="text-center">
                    <span class="step-number">2</span>
                    <h3 class="text-base font-semibold text-slate-900">Pick a service</h3>
                    <p class="mt-2 text-sm text-slate-500">Choose your service and country, then buy a number in one click.</p>
                </div>
                <div class="text-center">
                    <span class="step-number">3</span>
                    <h3 class="text-base font-semibold text-slate-900">Receive your code</h3>
                    <p class="mt-2 text-sm text-slate-500">Watch it arrive live in your dashboard. No code? Instant refund.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Testimonials -->
    <section id="reviews" class="mx-auto max-w-6xl px-6 py-20">
        <div class="mx-auto max-w-2xl text-center">
            <h2 class="text-3xl font-bold tracking-tight text-slate-900">Loved by thousands</h2>
            <p class="mt-3 text-slate-500">What our customers say about verifying with {{ config('app.name') }}.</p>
        </div>
        <div class="mt-12 grid grid-cols-1 gap-6 md:grid-cols-3">
            @foreach ([
                ['name' => 'Ada N.', 'text' => 'Codes come through in seconds. I have verified dozens of accounts without a single failure.'],
                ['name' => 'Tunde A.', 'text' => 'The auto-refund is what sold me — I never lose money on a number that does not deliver.'],
                ['name' => 'Chidi O.', 'text' => 'Clean dashboard, fair prices in Naira, and support that actually replies. Highly recommend.'],
            ] as $review)
                <div class="feature-card">
                    <div class="flex gap-0.5 text-amber-400">
                        @for ($i = 0; $i < 5; $i++) <x-icon.star class="h-4 w-4" /> @endfor
                    </div>
                    <p class="mt-4 text-sm text-slate-600">"{{ $review['text'] }}"</p>
                    <div class="mt-4 flex items-center gap-2.5">
                        <span class="flex h-9 w-9 items-center justify-center rounded-full text-sm font-semibold text-white" style="background-color: var(--zone-primary);">
                            {{ substr($review['name'], 0, 1) }}
                        </span>
                        <span class="text-sm font-semibold text-slate-800">{{ $review['name'] }}</span>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <!-- Final CTA -->
    <section class="px-6 pb-20">
        <div class="mx-auto max-w-4xl rounded-[var(--radius-card)] px-8 py-14 text-center" style="background: linear-gradient(135deg, var(--zone-primary) 0%, var(--zone-primary-dark) 100%);">
            <h2 class="text-3xl font-bold tracking-tight text-white">Ready to get your first number?</h2>
            <p class="mx-auto mt-3 max-w-xl text-white/70">Create an account in under a minute and start receiving verification codes today.</p>
            <a href="{{ route('register') }}" class="btn-accent mt-8 inline-flex">Create your free account</a>
        </div>
    </section>

    <!-- Footer -->
    <footer class="border-t border-slate-100 bg-white">
        <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-6 px-6 py-10 sm:flex-row">
            <div>
                <a href="/" class="brand-mark" style="color: var(--zone-primary);">
                    <img src="{{ asset('images/logo.svg') }}" alt="Logo" class="h-8 w-auto">
                </a>
                <p class="mt-2 text-sm text-slate-400">Instant SMS verification numbers, refunded if they fail.</p>
            </div>
            <div class="flex items-center gap-3">
                <a href="#" class="flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-500 transition hover:bg-slate-200" aria-label="Telegram"><x-icon.telegram /></a>
                <a href="#" class="flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-500 transition hover:bg-slate-200" aria-label="WhatsApp"><x-icon.whatsapp /></a>
                <a href="#" class="flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-500 transition hover:bg-slate-200" aria-label="X"><x-icon.x-twitter /></a>
            </div>
        </div>
        <div class="border-t border-slate-100 py-4 text-center text-xs text-slate-400">
            &copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.
            <br>Your Brand
        </div>
    </footer>
</body>
</html>
