@php
    $wa = 'https://wa.link/w08po4';
    $portfolio = ['Ofisms.com', 'Perrysmsverify.com', 'Ninetofivesocials.com', 'Smsvilla.com', 'Rockysms.com', 'Samsmshub.com', 'Deraauth.com'];
@endphp
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Get Your Own SMS Reselling Website · {{ config('app.name') }}</title>
<meta name="description" content="We build you a complete SMS verification reselling website in 7 days — wallet, live OTPs, auto-refunds, admin panel. ₦300,000." />
@include('partials.favicon')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: { extend: {
      colors: {
        pine:  { DEFAULT: '#122f29', 800: '#0e2621', 700: '#173a32', 600: '#1e463c', 500: '#2a5a4e' },
        gold:  { DEFAULT: '#a38857', bright: '#c6a86e', deep: '#8c7146' },
        cream: '#f4f2ec', sand: '#e9dfcc', wa: '#25D366',
      },
      fontFamily: { sans: ['Poppins', 'sans-serif'], mono: ['"JetBrains Mono"', 'monospace'] },
    } }
  }
</script>
<style>
  body { background:#f4f2ec; }
  html, body { overflow-x: clip; max-width: 100%; }
  @keyframes rise { from { opacity:0; transform: translateY(14px); } to { opacity:1; transform:none; } }
  .rise { animation: rise .7s cubic-bezier(.2,.7,.2,1) both; }
  @keyframes wapulse { 0%,100% { box-shadow: 0 0 0 0 rgba(37,211,102,.5); } 50% { box-shadow: 0 0 0 12px rgba(37,211,102,0); } }
  .wa-pulse { animation: wapulse 2.4s ease-in-out infinite; }
  .grid-glow { background:
     radial-gradient(60% 60% at 15% 0%, rgba(163,136,87,.18), transparent 60%),
     radial-gradient(50% 50% at 100% 20%, rgba(42,90,78,.35), transparent 60%); }
  @media (prefers-reduced-motion: reduce) { .rise, .wa-pulse { animation: none; } }
</style>
@include('partials.tiktok-pixel')
</head>
<body class="font-sans text-pine antialiased">

<!-- ============ HERO (dark pine) ============ -->
<header class="relative overflow-hidden bg-pine text-white">
  <div class="grid-glow pointer-events-none absolute inset-0"></div>

  <div class="relative mx-auto flex max-w-6xl items-center justify-between px-5 pt-6">
    <img src="{{ asset('Logo/logo-white.png') }}" alt="{{ config('app.name') }}" class="h-6 w-auto sm:h-7">
    <a href="{{ $wa }}" target="_blank" rel="noopener"
       class="inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-2 text-sm font-semibold text-white ring-1 ring-white/15 backdrop-blur transition hover:bg-white/15">
      <x-icon.whatsapp class="h-4 w-4 text-wa" /> Chat now
    </a>
  </div>

  <div class="relative mx-auto grid max-w-6xl items-center gap-10 px-5 pb-16 pt-12 sm:pb-20 sm:pt-16 lg:grid-cols-[1.05fr_.95fr] lg:gap-8">
    <div class="rise">
      <span class="inline-flex items-center gap-2 rounded-full bg-gold/15 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-gold-bright ring-1 ring-gold/25">
        <span class="h-1.5 w-1.5 rounded-full bg-gold-bright"></span> Done-for-you · 7-day build
      </span>

      <h1 class="mt-5 text-4xl font-extrabold leading-[1.05] tracking-tight sm:text-5xl lg:text-[3.4rem]">
        Get your own <span class="text-gold-bright">SMS reselling</span> website.
      </h1>

      <p class="mt-5 max-w-xl text-base leading-relaxed text-cream/75 sm:text-lg">
        We build you a complete number-selling platform — wallet funding, live OTP delivery,
        automatic refunds and a full admin panel. Ready to take paying customers. Exactly like this one.
      </p>

      <!-- Price -->
      <div class="mt-7 flex flex-wrap items-end gap-x-4 gap-y-2">
        <div class="font-mono text-4xl font-bold text-white sm:text-5xl">₦300,000</div>
        <div class="pb-1 text-sm text-cream/60">one-time · your site, fully yours</div>
      </div>

      <!-- CTAs -->
      <div class="mt-7 flex flex-col gap-3 sm:flex-row sm:items-center">
        <a href="{{ $wa }}" target="_blank" rel="noopener"
           class="wa-pulse inline-flex items-center justify-center gap-2.5 rounded-full bg-wa px-7 py-4 text-base font-bold text-white shadow-lg transition hover:-translate-y-0.5 hover:brightness-105 active:translate-y-0">
          <x-icon.whatsapp class="h-5 w-5" /> Start on WhatsApp
        </a>
        <a href="#work" class="inline-flex items-center justify-center gap-2 rounded-full px-5 py-4 text-sm font-semibold text-cream/80 ring-1 ring-white/15 transition hover:bg-white/5">
          See sites we've built
        </a>
      </div>

      <p class="mt-4 text-xs text-cream/45">Pay ₦200,000 to start, ₦100,000 on delivery. Delivered in 7 days.</p>
    </div>

    <!-- Signature: a browser mock of "your site" -->
    <div class="rise" style="animation-delay:.12s">
      <div class="mx-auto max-w-md overflow-hidden rounded-2xl bg-white/5 ring-1 ring-white/10 shadow-2xl backdrop-blur">
        <div class="flex items-center gap-1.5 border-b border-white/10 px-4 py-3">
          <span class="h-2.5 w-2.5 rounded-full bg-white/25"></span>
          <span class="h-2.5 w-2.5 rounded-full bg-white/25"></span>
          <span class="h-2.5 w-2.5 rounded-full bg-white/25"></span>
          <span class="ml-3 rounded-md bg-white/10 px-3 py-1 text-[11px] text-cream/60">yoursite.com</span>
        </div>
        <div class="space-y-3 p-4 sm:p-5">
          <div class="flex items-center justify-between">
            <div class="text-sm font-semibold text-white">Buy a Number</div>
            <div class="rounded-full bg-gold/20 px-2.5 py-1 text-[11px] font-semibold text-gold-bright">₦ Wallet</div>
          </div>
          @foreach (['WhatsApp' => '₦1,200', 'Telegram' => '₦900', 'Google / Gmail' => '₦1,050'] as $svc => $price)
            <div class="flex items-center justify-between rounded-xl bg-white/5 px-3.5 py-3 ring-1 ring-white/5">
              <div class="flex items-center gap-3">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-gold/15 text-xs font-bold text-gold-bright">{{ substr($svc,0,1) }}</span>
                <div>
                  <div class="text-[13px] font-medium text-white">{{ $svc }}</div>
                  <div class="text-[11px] text-cream/50">from {{ $price }}</div>
                </div>
              </div>
              <span class="rounded-lg bg-wa/90 px-3 py-1.5 text-[11px] font-bold text-white">Buy</span>
            </div>
          @endforeach
        </div>
      </div>
    </div>
  </div>
</header>

<!-- ============ DEAL TERMS ============ -->
<section class="mx-auto max-w-6xl px-5 py-14 sm:py-16">
  <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
    @foreach ([
      ['₦200,000', 'Deposit to start', 'Secures your build slot and kicks off the project.'],
      ['₦100,000', 'Balance on delivery', 'You pay the rest only once your site is delivered.'],
      ['7 days', 'Start to finish', 'Your complete platform, live and ready for customers.'],
    ] as [$big, $label, $desc])
      <div class="rounded-2xl bg-white p-6 ring-1 ring-pine/5 shadow-[0_10px_30px_-18px_rgba(18,47,41,.4)]">
        <div class="font-mono text-3xl font-bold text-pine">{{ $big }}</div>
        <div class="mt-1 text-sm font-semibold text-pine">{{ $label }}</div>
        <p class="mt-2 text-sm leading-relaxed text-pine/55">{{ $desc }}</p>
      </div>
    @endforeach
  </div>
</section>

<!-- ============ WHAT YOU GET ============ -->
<section class="mx-auto max-w-6xl px-5 pb-4">
  <h2 class="text-2xl font-bold tracking-tight text-pine sm:text-3xl">Everything your customers need, built in.</h2>
  <div class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
    @foreach ([
      ['Naira wallet funding', 'Customers top up and pay in ₦ — you keep the markup on every sale.'],
      ['Live OTP delivery', 'Numbers and codes appear in real time, no refresh needed.'],
      ['Automatic refunds', 'If a code never arrives, the customer is refunded automatically.'],
      ['Full admin panel', 'Manage services, pricing, users, deposits and profit from one dashboard.'],
      ['Your brand', 'Your name, your colours, your domain — the platform is entirely yours.'],
      ['Ready to sell', 'Delivered live and configured, so you can start taking customers day one.'],
    ] as [$t, $d])
      <div class="rounded-2xl bg-white p-5 ring-1 ring-pine/5 transition hover:-translate-y-0.5 hover:shadow-lg">
        <div class="grid h-9 w-9 place-items-center rounded-lg bg-pine text-gold-bright">
          <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M4 10.5l4 4 8-9" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </div>
        <div class="mt-3 text-[15px] font-semibold text-pine">{{ $t }}</div>
        <p class="mt-1.5 text-sm leading-relaxed text-pine/55">{{ $d }}</p>
      </div>
    @endforeach
  </div>
</section>

<!-- ============ PORTFOLIO ============ -->
<section id="work" class="mx-auto max-w-6xl px-5 py-14 sm:py-16">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <h2 class="text-2xl font-bold tracking-tight text-pine sm:text-3xl">Sites we've already built.</h2>
    <span class="text-sm text-pine/50">Real, live platforms.</span>
  </div>

  <div class="mt-8 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
    @foreach ($portfolio as $site)
      @php($host = strtolower($site))
      <a href="https://{{ $host }}" target="_blank" rel="noopener"
         class="group flex items-center justify-between gap-3 rounded-2xl bg-white p-4 ring-1 ring-pine/5 transition hover:-translate-y-0.5 hover:shadow-lg">
        <span class="flex min-w-0 items-center gap-3">
          <span class="relative grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-xl bg-cream ring-1 ring-pine/5">
            <span class="text-sm font-bold text-pine">{{ strtoupper(substr($site,0,1)) }}</span>
            <img src="https://icons.duckduckgo.com/ip3/{{ $host }}.ico" alt="" loading="lazy" onerror="this.remove()" class="absolute inset-0 h-full w-full bg-cream object-contain p-2">
          </span>
          <span class="min-w-0">
            <span class="block truncate text-[15px] font-semibold text-pine">{{ $site }}</span>
            <span class="block text-xs text-pine/45">Visit site</span>
          </span>
        </span>
        <svg class="h-4 w-4 shrink-0 text-pine/30 transition group-hover:translate-x-0.5 group-hover:text-gold" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M7 5l5 5-5 5" stroke-linecap="round" stroke-linejoin="round"/></svg>
      </a>
    @endforeach
  </div>
</section>

<!-- ============ OTHER SERVICES ============ -->
<section class="mx-auto max-w-6xl px-5 pb-14">
  <div class="rounded-2xl bg-pine/5 p-6 ring-1 ring-pine/5 sm:flex sm:items-center sm:justify-between sm:gap-6">
    <div>
      <h3 class="text-lg font-bold text-pine">Want something else?</h3>
      <p class="mt-1 text-sm text-pine/60">We also build boosting sites, logs platforms, eSIM stores and more.</p>
      <div class="mt-3 flex flex-wrap gap-2">
        @foreach (['Boosting', 'Logs website', 'eSIM store', 'Custom'] as $chip)
          <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-pine ring-1 ring-pine/10">{{ $chip }}</span>
        @endforeach
      </div>
    </div>
    <a href="{{ $wa }}" target="_blank" rel="noopener" class="mt-4 inline-flex shrink-0 items-center gap-2 rounded-full bg-pine px-5 py-3 text-sm font-semibold text-white transition hover:bg-pine-600 sm:mt-0">
      <x-icon.whatsapp class="h-4 w-4 text-wa" /> DM us
    </a>
  </div>
</section>

<!-- ============ FINAL CTA ============ -->
<section class="relative overflow-hidden bg-pine text-white">
  <div class="grid-glow pointer-events-none absolute inset-0"></div>
  <div class="relative mx-auto max-w-3xl px-5 py-16 text-center sm:py-20">
    <h2 class="text-3xl font-extrabold tracking-tight sm:text-4xl">Ready to own your platform?</h2>
    <p class="mx-auto mt-3 max-w-xl text-cream/70">Message us on WhatsApp and we'll get your reseller website started today.</p>
    <a href="{{ $wa }}" target="_blank" rel="noopener"
       class="wa-pulse mt-7 inline-flex items-center justify-center gap-2.5 rounded-full bg-wa px-8 py-4 text-base font-bold text-white shadow-lg transition hover:-translate-y-0.5 hover:brightness-105">
      <x-icon.whatsapp class="h-5 w-5" /> Start on WhatsApp
    </a>

    <!-- Serious-buyers note -->
    <p class="mx-auto mt-6 max-w-md rounded-xl bg-white/5 px-4 py-3 text-xs leading-relaxed text-cream/60 ring-1 ring-white/10">
      Serious enquiries only, please. Kindly reach out only if you're ready to invest the full ₦300,000 for your reseller site.
    </p>
  </div>

  <div class="relative border-t border-white/10 px-5 py-5 text-center text-xs text-cream/40">
    © {{ date('Y') }} {{ config('app.name') }}. All rights reserved.
  </div>
</section>

<!-- Sticky mobile WhatsApp bar -->
<div class="fixed inset-x-0 bottom-0 z-50 border-t border-pine/10 bg-white/95 p-3 backdrop-blur sm:hidden">
  <a href="{{ $wa }}" target="_blank" rel="noopener"
     class="flex items-center justify-center gap-2.5 rounded-full bg-wa px-6 py-3.5 text-base font-bold text-white shadow-lg">
    <x-icon.whatsapp class="h-5 w-5" /> Start on WhatsApp — ₦300k
  </a>
</div>
<div class="h-20 sm:hidden"></div>

</body>
</html>
