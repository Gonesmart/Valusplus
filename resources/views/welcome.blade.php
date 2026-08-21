<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>{{ config('app.name') }} — Digital Services Platform</title>
<meta name="description" content="Access digital connectivity, virtual numbers, travel eSIM data and digital products through {{ config('app.name') }}, all from one simple platform." />
@include('partials.favicon')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: {
      extend: {
        colors: {
          pine:  { DEFAULT: '#122f29', 700: '#173a32', 600: '#1e463c', 500: '#2a5a4e' },
          gold:  { DEFAULT: '#a38857', bright: '#b89b68', deep: '#8c7146' },
          cream: '#f1f1f0',
          sand:  '#e9dfcc',
          muted: '#5b6b65',
        },
        fontFamily: {
          sans: ['Poppins', 'sans-serif'],
          mono: ['"JetBrains Mono"', 'monospace'],
        },
      }
    }
  }
</script>
<style>
  body { background: #f1f1f0; }
  /* Never let the page scroll sideways on mobile (clip, not hidden, so the
     sticky header keeps working). */
  html, body { overflow-x: clip; max-width: 100%; }
  .tabnum { font-variant-numeric: tabular-nums; }
  .card-soft { box-shadow: 0 1px 2px rgba(18,47,41,.05), 0 18px 40px -24px rgba(18,47,41,.35); }
  .reveal { opacity: 0; transform: translateY(20px); transition: opacity .7s cubic-bezier(.2,.7,.2,1), transform .7s cubic-bezier(.2,.7,.2,1); }
  .js .reveal { opacity: 0; }
  .reveal.in { opacity: 1; transform: none; }
  html:not(.js) .reveal { opacity: 1; transform: none; }
  @keyframes blip { 0%,100%{opacity:1} 50%{opacity:.3} }
  .blip { animation: blip 1.4s ease-in-out infinite; }
  @keyframes drop { from{opacity:0;transform:translateY(8px)} to{opacity:1;transform:none} }
  .drop { animation: drop .5s both; }
  /* Modern micro-interactions: a soft lift on hover (desktop) and a press on
     tap (mobile), on a springy easing so nothing feels stiff. */
  .lift { transition: transform .28s cubic-bezier(.2,.8,.2,1), box-shadow .28s cubic-bezier(.2,.8,.2,1); will-change: transform; }
  .lift:hover { transform: translateY(-4px); }
  .press { transition: transform .18s cubic-bezier(.2,.8,.2,1); }
  .press:hover { transform: translateY(-2px); }
  .press:active { transform: scale(.96); }
  @media (prefers-reduced-motion: reduce){ .reveal{opacity:1;transform:none;transition:none} .blip,.drop{animation:none} .lift:hover,.press:hover,.press:active{transform:none} }
  .grain-dark { background-image: none; }
</style>
@include('partials.tiktok-pixel')
@include('partials.snapchat-pixel')
</head>
<body class="font-sans text-pine antialiased selection:bg-gold/30">

@include('partials.site-header')

<main class="mx-auto max-w-6xl px-5">

  <!-- HERO -->
  <section class="pt-6">
    <div class="relative overflow-hidden rounded-[1.75rem] bg-pine grain-dark text-cream card-soft">
      <div class="relative z-10 grid lg:grid-cols-[1.1fr_.9fr] gap-5 sm:gap-8 p-5 sm:p-10 lg:p-12 items-center">
        <div>
          <span class="inline-flex items-center gap-2 whitespace-nowrap rounded-full bg-cream/10 border border-cream/15 px-2.5 py-1 text-[10.5px] sm:text-xs text-cream/80">
            <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-gold blip"></span> Virtual numbers · Travel eSIMs · Digital marketplace
          </span>
          <h1 class="mt-4 sm:mt-5 font-800 leading-[1.05] tracking-tight text-[1.9rem] sm:text-5xl lg:text-[3.4rem]">
            One simple platform.<br><span class="text-gold">Your digital services, simplified.</span>
          </h1>
          <p class="mt-3 sm:mt-5 max-w-md text-sm sm:text-base text-cream/70 leading-relaxed">
            Access digital connectivity, travel eSIMs, and a vetted digital marketplace, all from one account. Automatic refunds if a number or eSIM fails to deliver, buyer protection on every order.
          </p>
          <div class="mt-5 sm:mt-7 flex flex-wrap items-center gap-3">
            <a href="{{ route('register') }}" class="press inline-flex items-center gap-2 rounded-full bg-gold hover:bg-gold-bright text-pine font-600 pl-5 pr-1.5 py-1.5 transition-colors">
              Get started free
              <span class="grid place-items-center h-8 w-8 rounded-full bg-pine text-gold"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 10h9M10 5l5 5-5 5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
            </a>
            <a href="#products" class="press inline-flex items-center gap-2 rounded-full border border-cream/20 bg-cream/5 px-5 py-3 text-cream/90 font-500 hover:bg-cream/10 transition-colors">Explore the platform</a>
          </div>
          <dl class="mt-6 sm:mt-9 grid grid-cols-3 gap-5 max-w-md border-t border-cream/10 pt-5 sm:pt-6">
            <div><dt class="font-700 text-xl sm:text-2xl">3</dt><dd class="text-xs text-cream/55 mt-0.5">products, one wallet</dd></div>
            <div><dt class="font-700 text-xl sm:text-2xl">100%</dt><dd class="text-xs text-cream/55 mt-0.5">auto-refund on fails</dd></div>
            <div><dt class="font-700 text-xl sm:text-2xl">100+</dt><dd class="text-xs text-cream/55 mt-0.5">countries</dd></div>
          </dl>
        </div>

        <!-- live ticket, sits in the hero's 2nd column on desktop only -->
        <div class="relative hidden lg:block">
          @include('partials.live-ticket')
        </div>
      </div>
    </div>
  </section>

  <!-- Live ticket as its own section below the hero on phone/tablet -->
  <section class="mt-4 lg:hidden">
    @include('partials.live-ticket')
  </section>

  <!-- TRUST STRIP -->
  <section class="mt-4">
    <div class="rounded-2xl bg-white border border-pine/5 card-soft px-5 py-4 flex flex-wrap items-center justify-center gap-x-8 gap-y-2 text-sm text-muted">
      <span class="text-xs uppercase tracking-wider text-gold-deep font-600">Available in</span>
      <span class="font-600 text-pine">United States</span><span class="font-600 text-pine">United Kingdom</span>
      <span class="font-600 text-pine">Canada</span><span class="font-600 text-pine">Nigeria</span>
      <span class="font-600 text-pine">India</span><span class="font-600 text-pine">Europe</span>
      <span class="text-muted">+ 100 more countries</span>
    </div>
  </section>

  <!-- THREE PRODUCTS -->
  <section id="products" class="mt-14 scroll-mt-20">
    <div class="text-center max-w-xl mx-auto reveal">
      <span class="inline-flex items-center gap-2 rounded-full bg-sand text-gold-deep px-3 py-1 text-xs font-600 uppercase tracking-wide">One platform</span>
      <h2 class="mt-3 font-700 text-2xl sm:text-3xl tracking-tight">Everything runs on a single Naira balance</h2>
      <p class="mt-3 text-muted">Add balance once, then connect, travel, and shop, without juggling separate accounts.</p>
    </div>
    <div class="mt-8 grid md:grid-cols-3 gap-5">
      <!-- SMS -->
      <a href="{{ route('register') }}" class="reveal lift group rounded-2xl bg-white border border-pine/5 card-soft p-6 flex flex-col">
        <div class="grid place-items-center h-12 w-12 rounded-xl bg-pine text-gold"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h16v12H5l-1 4V4Z" stroke-linejoin="round"/><path d="M8 9h8M8 12h5"/></svg></div>
        <h3 class="mt-5 font-700 text-lg text-pine">Virtual Numbers</h3>
        <p class="mt-1.5 text-sm text-muted leading-relaxed flex-1">Access virtual numbers across supported destinations for legitimate digital communication and supported online services. If a number fails to deliver, you are refunded automatically.</p>
        <span class="mt-4 inline-flex items-center gap-1.5 text-sm font-600 text-gold-deep">Get a number <span class="transition-transform group-hover:translate-x-1">&rarr;</span></span>
      </a>
      <!-- eSIM -->
      <a href="{{ route('register') }}" class="reveal lift group rounded-2xl bg-white border border-pine/5 card-soft p-6 flex flex-col" style="transition-delay:.08s">
        <div class="grid place-items-center h-12 w-12 rounded-xl bg-pine text-gold"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M3.5 9h17M3.5 15h17M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18" stroke-linecap="round"/></svg></div>
        <h3 class="mt-5 font-700 text-lg text-pine">Travel eSIMs</h3>
        <p class="mt-1.5 text-sm text-muted leading-relaxed flex-1">Instant data plans for 100+ countries. Install by QR in minutes, no physical SIM, no roaming bills. Refunded if a plan fails to activate.</p>
        <span class="mt-4 inline-flex items-center gap-1.5 text-sm font-600 text-gold-deep">Browse eSIMs <span class="transition-transform group-hover:translate-x-1">&rarr;</span></span>
      </a>
      <!-- Marketplace -->
      <a href="{{ route('register') }}" class="reveal lift group rounded-2xl bg-white border border-pine/5 card-soft p-6 flex flex-col" style="transition-delay:.16s">
        <div class="grid place-items-center h-12 w-12 rounded-xl bg-pine text-gold"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 7h16l-1 12H5L4 7Z" stroke-linejoin="round"/><path d="M9 7a3 3 0 0 1 6 0" stroke-linecap="round"/></svg></div>
        <h3 class="mt-5 font-700 text-lg text-pine">Digital Marketplace</h3>
        <p class="mt-1.5 text-sm text-muted leading-relaxed flex-1">Buy digital products from vetted vendors, delivered instantly. Every order is covered by 48-hour buyer protection.</p>
        <span class="mt-4 inline-flex items-center gap-1.5 text-sm font-600 text-gold-deep">Visit the marketplace <span class="transition-transform group-hover:translate-x-1">&rarr;</span></span>
      </a>
    </div>
  </section>

  <!-- LIVE PRICING -->
  <section id="pricing" class="mt-14 scroll-mt-20">
    <div class="flex items-end justify-between gap-4">
      <div class="reveal">
        <span class="inline-flex items-center gap-2 rounded-full bg-sand text-gold-deep px-3 py-1 text-xs font-600 uppercase tracking-wide">Live pricing</span>
        <h2 class="mt-3 font-700 text-2xl sm:text-3xl tracking-tight">Number prices by destination</h2>
        <p class="mt-2 text-muted text-sm">Pick a country to see current prices per number, in Naira. You only pay when you get one.</p>
      </div>
      <a href="{{ route('pricing') }}" class="hidden sm:inline-flex items-center gap-1.5 rounded-full bg-pine text-cream text-sm font-500 px-4 py-2 hover:bg-pine-600 transition-colors">See full pricing</a>
    </div>

    <div class="reveal mt-6 rounded-2xl bg-white border border-pine/5 card-soft p-5 sm:p-6">
      <label class="block max-w-xs">
        <span class="block text-sm font-600 text-pine">Destination</span>
        <select id="homePricingCountry" class="mt-1.5 w-full rounded-xl border border-pine/15 bg-cream/40 px-4 py-2.5 text-pine focus:outline-none focus:ring-2 focus:ring-gold/40">
          @foreach ($countries ?? collect() as $country)
            <option value="{{ $country }}" @selected($country === ($defaultCountry ?? ''))>{{ trim(\App\Support\CountryFlag::emoji($country).' '.$country) }}</option>
          @endforeach
        </select>
      </label>
      <div id="homePriceGrid" class="mt-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-3" aria-live="polite">
        <p class="text-sm text-muted">Loading prices…</p>
      </div>
      <div class="mt-5 sm:hidden">
        <a href="{{ route('pricing') }}" class="inline-flex w-full items-center justify-center gap-1.5 rounded-full bg-pine text-cream text-sm font-500 px-4 py-2.5 hover:bg-pine-600 transition-colors">See full pricing</a>
      </div>
    </div>
  </section>

  <!-- HOW IT WORKS band -->
  <section id="how" class="mt-16">
    <div class="rounded-[1.5rem] bg-sand/70 border border-gold/15 p-8 sm:p-10">
      <div class="text-center max-w-xl mx-auto reveal">
        <h2 class="font-700 text-2xl sm:text-3xl tracking-tight">Up and running in three steps</h2>
        <p class="mt-3 text-muted">From sign-up to a code, an eSIM, or a digital product in hand.</p>
      </div>
      <div class="mt-9 grid md:grid-cols-3 gap-5">
        <div class="reveal lift rounded-2xl bg-white p-6 card-soft">
          <div class="grid place-items-center h-12 w-12 rounded-xl bg-pine text-gold"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h4"/></svg></div>
          <h3 class="mt-5 font-600 text-lg">1 · Add balance</h3>
          <p class="mt-1.5 text-sm text-muted leading-relaxed">Add balance to your account in Naira. It is ready to use across every service right away.</p>
        </div>
        <div class="reveal lift rounded-2xl bg-white p-6 card-soft" style="transition-delay:.08s">
          <div class="grid place-items-center h-12 w-12 rounded-xl bg-pine text-gold"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="m20 20-3-3" stroke-linecap="round"/></svg></div>
          <h3 class="mt-5 font-600 text-lg">2 · Pick what you need</h3>
          <p class="mt-1.5 text-sm text-muted leading-relaxed">A virtual number, a travel eSIM, or a marketplace product, chosen in one click at a fair Naira price.</p>
        </div>
        <div class="reveal lift rounded-2xl bg-white p-6 card-soft" style="transition-delay:.16s">
          <div class="grid place-items-center h-12 w-12 rounded-xl bg-pine text-gold"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 4h16v12H5l-1 4V4Z" stroke-linejoin="round"/><path d="M8 9h8M8 12h5"/></svg></div>
          <h3 class="mt-5 font-600 text-lg">3 · Get it instantly</h3>
          <p class="mt-1.5 text-sm text-muted leading-relaxed">Your number is ready right away, your eSIM installs by QR, and marketplace items are delivered on the spot, all backed by refunds or buyer protection.</p>
        </div>
      </div>
      <div class="mt-8 text-center">
        <a href="{{ route('register') }}" class="inline-flex items-center gap-2 rounded-full bg-pine text-cream font-600 pl-6 pr-1.5 py-1.5 hover:bg-pine-600 transition-colors">
          Create free account <span class="grid place-items-center h-8 w-8 rounded-full bg-gold text-pine"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 10h9M10 5l5 5-5 5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        </a>
      </div>
    </div>
  </section>

  <!-- WHY US -->
  <section id="why" class="mt-16 grid lg:grid-cols-2 gap-6 items-center">
    <div class="reveal">
      <h2 class="font-700 text-2xl sm:text-3xl tracking-tight">Why {{ config('app.name') }}?</h2>
      <p class="mt-3 text-muted max-w-md">One account for connectivity, data, and digital goods. Built for speed, priced fairly in Naira, and backed by refunds and buyer protection.</p>
      <ul class="mt-7 space-y-5">
        <li class="flex gap-4">
          <span class="grid place-items-center h-10 w-10 shrink-0 rounded-xl bg-sand text-gold-deep"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M13 3 4 14h7l-1 7 9-11h-7l1-7Z" stroke-linejoin="round"/></svg></span>
          <div><h3 class="font-600">Instant delivery</h3><p class="text-sm text-muted mt-0.5">Numbers are ready right away, eSIMs install by QR in minutes, and marketplace items are delivered the moment you pay.</p></div>
        </li>
        <li class="flex gap-4">
          <span class="grid place-items-center h-10 w-10 shrink-0 rounded-xl bg-sand text-gold-deep"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M4 12a8 8 0 1 0 3-6.2M4 4v4h4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
          <div><h3 class="font-600">Refunds &amp; buyer protection</h3><p class="text-sm text-muted mt-0.5">Numbers and eSIMs that fail to deliver are refunded automatically. Marketplace orders are covered for 48 hours.</p></div>
        </li>
        <li class="flex gap-4">
          <span class="grid place-items-center h-10 w-10 shrink-0 rounded-xl bg-sand text-gold-deep"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M12 3l7 3v5c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3Z" stroke-linejoin="round"/><path d="M9 12l2 2 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
          <div><h3 class="font-600">Private &amp; secure</h3><p class="text-sm text-muted mt-0.5">Keep your own number private, and buy from vendors we vet, with credentials encrypted at rest.</p></div>
        </li>
      </ul>
    </div>
    <div class="reveal rounded-[1.5rem] bg-pine grain-dark p-8 text-cream card-soft">
      <div class="grid grid-cols-2 gap-4">
        <div class="rounded-2xl bg-cream/5 border border-cream/10 p-5"><div class="font-700 text-3xl text-gold">99.9%</div><div class="text-sm text-cream/60 mt-1">Uptime</div></div>
        <div class="rounded-2xl bg-cream/5 border border-cream/10 p-5"><div class="font-700 text-3xl text-gold">100+</div><div class="text-sm text-cream/60 mt-1">Countries</div></div>
        <div class="rounded-2xl bg-cream/5 border border-cream/10 p-5"><div class="font-700 text-3xl text-gold">₦</div><div class="text-sm text-cream/60 mt-1">Multiple payment options</div></div>
        <div class="rounded-2xl bg-cream/5 border border-cream/10 p-5"><div class="font-700 text-3xl text-gold">24/7</div><div class="text-sm text-cream/60 mt-1">Support</div></div>
      </div>
    </div>
  </section>

  <!-- REVIEWS -->
  <section id="reviews" class="mt-16">
    <div class="rounded-[1.5rem] bg-pine grain-dark p-8 sm:p-10 text-cream card-soft">
      <div class="text-center max-w-xl mx-auto reveal">
        <span class="inline-flex items-center gap-2 rounded-full bg-cream/10 px-3 py-1 text-xs font-600 uppercase tracking-wide text-gold">Client reviews</span>
        <h2 class="mt-3 font-700 text-2xl sm:text-3xl tracking-tight">Trusted by customers every day</h2>
      </div>
      <div class="mt-8 grid md:grid-cols-3 gap-4">
        <figure class="reveal rounded-2xl bg-cream/5 border border-cream/10 p-6">
          <div class="text-gold text-sm">★★★★★</div>
          <blockquote class="mt-3 text-cream/80 text-sm leading-relaxed">"Everything just works. Numbers are ready in seconds and the dashboard is effortless."</blockquote>
          <figcaption class="mt-5 flex items-center gap-3"><span class="grid place-items-center h-9 w-9 rounded-full bg-gold text-pine font-700">F</span><span class="text-sm"><span class="block font-600">Frank CJ</span><span class="text-cream/50">Customer since 2024</span></span></figcaption>
        </figure>
        <figure class="reveal rounded-2xl bg-cream/5 border border-cream/10 p-6" style="transition-delay:.07s">
          <div class="text-gold text-sm">★★★★★</div>
          <blockquote class="mt-3 text-cream/80 text-sm leading-relaxed">"The automatic refund sold me, I never lose money on a number that doesn't deliver."</blockquote>
          <figcaption class="mt-5 flex items-center gap-3"><span class="grid place-items-center h-9 w-9 rounded-full bg-gold text-pine font-700">E</span><span class="text-sm"><span class="block font-600">Evare</span><span class="text-cream/50">Customer since 2025</span></span></figcaption>
        </figure>
        <figure class="reveal rounded-2xl bg-cream/5 border border-cream/10 p-6" style="transition-delay:.14s">
          <div class="text-gold text-sm">★★★★★</div>
          <blockquote class="mt-3 text-cream/80 text-sm leading-relaxed">"Clean dashboard, fair Naira prices, and support that actually replies. Recommend."</blockquote>
          <figcaption class="mt-5 flex items-center gap-3"><span class="grid place-items-center h-9 w-9 rounded-full bg-gold text-pine font-700">S</span><span class="text-sm"><span class="block font-600">Saint</span><span class="text-cream/50">Customer since 2023</span></span></figcaption>
        </figure>
      </div>
    </div>
  </section>

  <!-- FAQ -->
  <section id="faq" class="mt-16">
    <div class="text-center max-w-xl mx-auto reveal">
      <span class="inline-flex items-center gap-2 rounded-full bg-sand text-gold-deep px-3 py-1 text-xs font-600 uppercase tracking-wide">FAQ</span>
      <h2 class="mt-3 font-700 text-2xl sm:text-3xl tracking-tight">Frequently asked questions</h2>
    </div>
    <div class="mt-8 max-w-3xl mx-auto reveal">
      @include('partials.faq')
    </div>
    <p class="mt-6 text-center text-sm text-muted">Still curious? <a href="{{ route('faq') }}" class="text-gold-deep font-600 underline underline-offset-2">See all FAQs</a>.</p>
  </section>

  <!-- CTA -->
  <section class="mt-14 mb-16">
    <div class="rounded-[1.5rem] bg-sand/70 border border-gold/20 p-10 sm:p-14 text-center">
      <h2 class="font-700 text-2xl sm:text-4xl tracking-tight">Start with one account today</h2>
      <p class="mt-3 text-muted max-w-md mx-auto">Create an account in under a minute and access connectivity, travel eSIMs, and digital products from a single balance.</p>
      <a href="{{ route('register') }}" class="press mt-7 inline-flex items-center gap-2 whitespace-nowrap rounded-full bg-pine text-cream font-600 text-[15px] sm:text-base pl-5 sm:pl-6 pr-1.5 py-1.5 hover:bg-pine-600 transition-colors">
        Create free account <span class="grid place-items-center h-8 w-8 shrink-0 rounded-full bg-gold text-pine"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 10h9M10 5l5 5-5 5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
      </a>
    </div>
  </section>
</main>

@include('partials.site-footer')

<script>
  window.__PRICING_FEED = "{{ route('pricing.feed') }}";
  window.__REGISTER_URL = "{{ route('register') }}";
</script>
@verbatim
<script>
  document.documentElement.classList.add('js');
  const naira = n => "₦"+Number(n).toLocaleString("en-NG",{minimumFractionDigits:2,maximumFractionDigits:2});

  // Live pricing widget: pick a destination, fetch its prices, render cards.
  (function () {
    const sel = document.getElementById('homePricingCountry');
    const grid = document.getElementById('homePriceGrid');
    const FEED = window.__PRICING_FEED, REG = window.__REGISTER_URL || '/register';
    if (!grid || !FEED) return;
    function card(it) {
      const wrap = document.createElement('div');
      wrap.className = 'lift rounded-2xl bg-white border border-pine/5 card-soft p-5 flex flex-col';
      const name = document.createElement('h3');
      name.className = 'font-600 text-pine'; name.textContent = it.name;
      const row = document.createElement('div');
      row.className = 'mt-4 flex items-center justify-between';
      const price = document.createElement('span');
      price.className = 'font-700 text-pine tabnum'; price.textContent = 'from ' + naira(it.price_ngn);
      const btn = document.createElement('a');
      btn.href = REG; btn.className = 'press inline-flex items-center gap-1.5 rounded-full bg-gold hover:bg-gold-bright text-pine text-sm font-600 px-3.5 py-2 transition-colors'; btn.textContent = 'Get';
      row.appendChild(price); row.appendChild(btn);
      wrap.appendChild(name); wrap.appendChild(row);
      return wrap;
    }
    function render(items) {
      grid.innerHTML = '';
      if (!items || !items.length) {
        grid.innerHTML = '<p class="text-sm text-muted">No prices to show for this destination yet.</p>';
        return;
      }
      items.slice(0, 6).forEach(it => grid.appendChild(card(it)));
    }
    function load(country) {
      grid.innerHTML = '<p class="text-sm text-muted">Loading prices…</p>';
      fetch(FEED + '?country=' + encodeURIComponent(country), { headers: { 'Accept': 'application/json' } })
        .then(r => r.json()).then(d => render(d.items))
        .catch(() => { grid.innerHTML = '<p class="text-sm text-muted">Could not load prices. Please try again.</p>'; });
    }
    if (sel) { sel.addEventListener('change', () => load(sel.value)); load(sel.value); }
    else { grid.innerHTML = ''; }
  })();

  const reveals = document.querySelectorAll('.reveal');
  const io = new IntersectionObserver((es)=>es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target);}}),{threshold:.12,rootMargin:'0px 0px -8% 0px'});
  reveals.forEach(el=>io.observe(el));
  window.addEventListener('load',()=>setTimeout(()=>reveals.forEach(el=>el.classList.add('in')),2200));
</script>
@endverbatim
</body>
</html>
