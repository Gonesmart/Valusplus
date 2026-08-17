@php
    $wa = 'https://wa.link/w08po4';
    $portfolio = ['Valusplus.online', 'Ofisms.com', 'Perrysmsverify.com', 'Ninetofivesocials.com', 'Smsvilla.com', 'Rockysms.com', 'Samsmshub.com', 'Deraauth.com'];
@endphp
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Get Your Own SMS Reselling Website · {{ config('app.name') }}</title>
<meta name="description" content="We build you a complete SMS reselling website in 7 days. ₦300,000." />
@include('partials.favicon')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=JetBrains+Mono:wght@600;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: { extend: {
      colors: {
        pine: '#122f29', gold: { DEFAULT: '#a38857', bright: '#c6a86e' },
        grass: { DEFAULT: '#16c060', dark: '#12a350' }, wa: '#25D366', cream: '#f6f7f5',
      },
      fontFamily: { sans: ['Poppins', 'sans-serif'], mono: ['"JetBrains Mono"', 'monospace'] },
    } }
  }
</script>
<style>
  body { background:#ffffff; }
  html, body { overflow-x: clip; max-width: 100%; }
  @keyframes rise { from { opacity:0; transform: translateY(12px); } to { opacity:1; transform:none; } }
  .rise { animation: rise .6s cubic-bezier(.2,.7,.2,1) both; }
  @keyframes wapulse { 0%,100% { box-shadow: 0 0 0 0 rgba(22,192,96,.5); } 50% { box-shadow: 0 0 0 12px rgba(22,192,96,0); } }
  .wa-pulse { animation: wapulse 2.4s ease-in-out infinite; }
  @media (prefers-reduced-motion: reduce) { .rise, .wa-pulse { animation: none; } }
</style>
@include('partials.tiktok-pixel')
</head>
<body class="font-sans text-pine antialiased">

<!-- ============ TOP WARNING BAR ============ -->
<div class="w-full bg-amber-400 px-4 py-4 text-center">
  <p class="mx-auto flex max-w-4xl items-center justify-center gap-2.5 text-base font-extrabold uppercase leading-snug tracking-wide text-pine sm:text-lg">
    <svg class="h-6 w-6 shrink-0" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 5a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 5Zm0 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/></svg>
    Serious enquiries only. Please reach out only if you're ready to invest the full ₦300,000.
  </p>
  <p class="mx-auto mt-2 max-w-4xl text-sm font-bold leading-snug text-pine sm:text-base">
    Also building: boosting, logs and eSIM stores. Just DM us.
  </p>
</div>

<!-- ============ HERO ============ -->
<section class="mx-auto max-w-3xl px-5 pt-8 text-center sm:pt-12">
  <div class="rise">
    <span class="mt-10 inline-flex items-center gap-2 rounded-full bg-grass/10 px-4 py-1.5 text-xs font-bold uppercase tracking-wide text-grass-dark ring-1 ring-grass/20">
      Done-for-you · 7-day build
    </span>

    <h1 class="mx-auto mt-6 max-w-2xl text-4xl font-extrabold leading-[1.08] tracking-tight sm:text-6xl">
      Get your own <span class="text-grass">SMS reselling</span> website.
    </h1>

    <p class="mx-auto mt-5 max-w-xl text-lg text-pine/60">
      A complete number-selling platform, fully branded and ready to take paying customers.
    </p>

    <div class="mt-8 font-mono text-5xl font-bold sm:text-6xl">₦300,000</div>

    <div class="mt-8 flex justify-center">
      <a href="{{ $wa }}" target="_blank" rel="noopener"
         class="wa-pulse inline-flex items-center justify-center gap-2.5 rounded-full bg-grass px-8 py-4 text-lg font-bold text-white shadow-xl transition hover:-translate-y-0.5 hover:bg-grass-dark active:translate-y-0">
        <x-icon.whatsapp class="h-6 w-6" /> Start on WhatsApp
      </a>
    </div>

    <p class="mt-5 text-sm font-medium text-pine/45">₦200,000 to start · ₦100,000 on delivery · delivered in 7 days</p>
  </div>
</section>

<!-- ============ WHAT YOU GET ============ -->
<section class="mx-auto max-w-2xl px-5 py-16 text-center sm:py-20">
  <div class="mx-auto grid max-w-xl grid-cols-1 gap-x-8 gap-y-5 sm:grid-cols-2">
    @foreach ([
      'Naira wallet funding',
      'Live OTP delivery',
      'Automatic refunds',
      'Full admin panel',
      'Your brand & domain',
      'Live & ready to sell',
    ] as $feature)
      <div class="flex items-center justify-center gap-3 text-left">
        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-grass text-white">
          <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M4 10.5l4 4 8-9" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </span>
        <span class="text-[15px] font-semibold text-pine">{{ $feature }}</span>
      </div>
    @endforeach
  </div>
</section>

<!-- ============ PORTFOLIO ============ -->
<section class="bg-cream py-16 text-center sm:py-20">
  <div class="mx-auto max-w-4xl px-5">
    <h2 class="text-2xl font-extrabold tracking-tight sm:text-3xl">Sites we've already built</h2>
    <p class="mt-2 text-pine/50">Real, live reseller platforms.</p>

    <div class="mx-auto mt-9 grid max-w-3xl grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
      @foreach ($portfolio as $site)
        @php($host = strtolower($site))
        <a href="https://{{ $host }}" target="_blank" rel="noopener"
           class="group flex flex-col items-center gap-2.5 rounded-2xl bg-white p-5 ring-1 ring-pine/5 transition hover:-translate-y-0.5 hover:ring-grass/30 hover:shadow-lg">
          <span class="relative grid h-11 w-11 place-items-center overflow-hidden rounded-xl bg-cream ring-1 ring-pine/5">
            <span class="text-base font-bold text-pine">{{ strtoupper(substr($site,0,1)) }}</span>
            <img src="https://icons.duckduckgo.com/ip3/{{ $host }}.ico" alt="" loading="lazy" onerror="this.remove()" class="absolute inset-0 h-full w-full bg-cream object-contain p-2.5">
          </span>
          <span class="text-[13px] font-semibold text-pine group-hover:text-grass-dark">{{ $site }}</span>
        </a>
      @endforeach
    </div>
  </div>
</section>

<!-- ============ FINAL CTA ============ -->
<section class="bg-grass py-16 text-center text-white sm:py-20">
  <div class="mx-auto max-w-2xl px-5">
    <h2 class="text-3xl font-extrabold tracking-tight sm:text-4xl">Ready to own your platform?</h2>
    <p class="mx-auto mt-3 max-w-md text-white/85">Message us on WhatsApp and we'll start your reseller website today.</p>

    <div class="mt-8 flex justify-center">
      <a href="{{ $wa }}" target="_blank" rel="noopener"
         class="inline-flex items-center justify-center gap-2.5 rounded-full bg-white px-8 py-4 text-lg font-bold text-grass-dark shadow-xl transition hover:-translate-y-0.5 active:translate-y-0">
        <x-icon.whatsapp class="h-6 w-6 text-grass" /> Start on WhatsApp
      </a>
    </div>

    <p class="mx-auto mt-7 max-w-md text-sm text-white/70">
      Serious enquiries only. Please reach out only if you're ready to invest the full ₦300,000.
    </p>
    <p class="mt-6 text-xs text-white/55">Also building: boosting, logs and eSIM stores. Just DM us.</p>
  </div>
</section>

<!-- Sticky mobile WhatsApp bar -->
<div class="fixed inset-x-0 bottom-0 z-50 border-t border-pine/10 bg-white/95 p-3 backdrop-blur sm:hidden">
  <a href="{{ $wa }}" target="_blank" rel="noopener"
     class="flex items-center justify-center gap-2.5 rounded-full bg-grass px-6 py-3.5 text-base font-bold text-white shadow-lg">
    <x-icon.whatsapp class="h-5 w-5" /> Start on WhatsApp · ₦300k
  </a>
</div>
<div class="h-20 sm:hidden"></div>

</body>
</html>
