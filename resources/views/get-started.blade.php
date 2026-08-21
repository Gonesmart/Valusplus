<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>{{ config('app.name') }} — Digital Services Platform</title>
<meta name="description" content="Access digital connectivity, eSIM services and digital products through {{ config('app.name') }}." />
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
  html, body { overflow-x: clip; max-width: 100%; }
  .card-soft { box-shadow: 0 1px 2px rgba(18,47,41,.05), 0 18px 40px -24px rgba(18,47,41,.35); }
  .grain-dark { background-image: none; }
  .press { transition: transform .18s cubic-bezier(.2,.8,.2,1); }
  .press:hover { transform: translateY(-2px); }
  .press:active { transform: scale(.96); }
  .lift { transition: transform .28s cubic-bezier(.2,.8,.2,1), box-shadow .28s cubic-bezier(.2,.8,.2,1); }
  .lift:hover { transform: translateY(-4px); }
  @media (prefers-reduced-motion: reduce){ .lift:hover,.press:hover,.press:active{transform:none} }
</style>
@include('partials.tiktok-pixel')
@include('partials.snapchat-pixel')
</head>
<body class="font-sans text-pine antialiased selection:bg-gold/30 flex min-h-screen flex-col">

<!-- Minimal top bar: logo + sign in, keeps focus on the primary CTA -->
<header class="sticky top-0 z-40 bg-cream/85 backdrop-blur border-b border-pine/5">
  <nav class="mx-auto max-w-5xl px-5 h-16 flex items-center justify-between">
    <a href="/" class="flex items-center" aria-label="{{ config('app.name') }} home">
      <x-brand-logo img-class="h-6 w-auto sm:h-8" />
    </a>
    <a href="{{ route('login') }}" class="text-sm font-500 text-pine hover:text-gold transition-colors px-3 py-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold rounded-full">Sign In</a>
  </nav>
</header>

<main class="flex-1">

  <!-- HERO -->
  <section class="mx-auto max-w-5xl px-5 pt-8 sm:pt-12">
    <div class="relative overflow-hidden rounded-[1.75rem] bg-pine grain-dark text-cream card-soft">
      <div class="relative z-10 px-6 py-12 sm:px-12 sm:py-16 text-center max-w-2xl mx-auto">
        <span class="inline-flex items-center gap-2 rounded-full bg-cream/10 border border-cream/15 px-3 py-1 text-xs text-cream/80">
          <span class="h-1.5 w-1.5 rounded-full bg-gold"></span> One platform, many digital services
        </span>
        <h1 class="mt-5 font-800 leading-[1.08] tracking-tight text-[2rem] sm:text-5xl">
          Your Digital Services,<br><span class="text-gold">All in One Place.</span>
        </h1>
        <p class="mt-4 sm:mt-5 mx-auto max-w-md text-sm sm:text-base text-cream/70 leading-relaxed">
          {{ config('app.name') }} brings convenient digital connectivity and online services together in one simple platform.
        </p>
        <div class="mt-7 flex flex-col sm:flex-row items-center justify-center gap-3">
          <a href="{{ route('register') }}" class="press inline-flex items-center gap-2 rounded-full bg-gold hover:bg-gold-bright text-pine font-600 pl-6 pr-1.5 py-1.5 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-cream">
            Create Your Account
            <span class="grid place-items-center h-8 w-8 rounded-full bg-pine text-gold"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 10h9M10 5l5 5-5 5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
          </a>
          <a href="{{ route('login') }}" class="text-sm text-cream/70 hover:text-cream transition-colors">Already have an account? <span class="font-600 text-cream underline underline-offset-2">Sign In</span></a>
        </div>
      </div>
    </div>
  </section>

  <!-- BENEFITS -->
  <section class="mx-auto max-w-5xl px-5 mt-10 sm:mt-14">
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="lift rounded-2xl bg-white border border-pine/5 card-soft p-6">
        <div class="grid place-items-center h-11 w-11 rounded-xl bg-sand text-gold-deep"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" stroke-linecap="round"/><path d="M10 17l5-5-5-5M15 12H3" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
        <h3 class="mt-4 font-600 text-pine">Easy account access</h3>
        <p class="mt-1.5 text-sm text-muted leading-relaxed">Create an account in under a minute and sign in from anywhere.</p>
      </div>
      <div class="lift rounded-2xl bg-white border border-pine/5 card-soft p-6">
        <div class="grid place-items-center h-11 w-11 rounded-xl bg-sand text-gold-deep"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg></div>
        <h3 class="mt-4 font-600 text-pine">Multiple digital services</h3>
        <p class="mt-1.5 text-sm text-muted leading-relaxed">Virtual numbers, travel eSIM data, and a digital marketplace in one place.</p>
      </div>
      <div class="lift rounded-2xl bg-white border border-pine/5 card-soft p-6">
        <div class="grid place-items-center h-11 w-11 rounded-xl bg-sand text-gold-deep"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M13 3 4 14h7l-1 7 9-11h-7l1-7Z" stroke-linejoin="round"/></svg></div>
        <h3 class="mt-4 font-600 text-pine">Simple user experience</h3>
        <p class="mt-1.5 text-sm text-muted leading-relaxed">A clean dashboard that keeps everything a click away.</p>
      </div>
      <div class="lift rounded-2xl bg-white border border-pine/5 card-soft p-6">
        <div class="grid place-items-center h-11 w-11 rounded-xl bg-sand text-gold-deep"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M3.5 9h17M3.5 15h17M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18" stroke-linecap="round"/></svg></div>
        <h3 class="mt-4 font-600 text-pine">Convenient online platform</h3>
        <p class="mt-1.5 text-sm text-muted leading-relaxed">Available whenever you need it, across supported destinations.</p>
      </div>
    </div>
  </section>

  <!-- LIVE NUMBER PRICING -->
  <section class="mx-auto max-w-5xl px-5 mt-12 sm:mt-16">
    <div class="rounded-[1.5rem] bg-white border border-pine/5 card-soft p-6 sm:p-8">
      <div class="max-w-xl">
        <span class="inline-flex items-center gap-2 rounded-full bg-sand text-gold-deep px-3 py-1 text-xs font-600 uppercase tracking-wide">Pricing</span>
        <h2 class="mt-3 font-700 text-2xl sm:text-3xl tracking-tight">See number prices before you sign up</h2>
        <p class="mt-2 text-muted text-sm">Choose a destination to see current prices per number, shown in Naira. You only pay when you get one.</p>
      </div>
      <label class="mt-5 block max-w-xs">
        <span class="block text-sm font-600 text-pine">Destination</span>
        <select id="landingPricingCountry" class="mt-1.5 w-full rounded-xl border border-pine/15 bg-cream/40 px-4 py-2.5 text-pine focus:outline-none focus:ring-2 focus:ring-gold/40">
          @foreach ($countries ?? collect() as $country)
            <option value="{{ $country }}" @selected($country === ($defaultCountry ?? ''))>{{ trim(\App\Support\CountryFlag::emoji($country).' '.$country) }}</option>
          @endforeach
        </select>
      </label>
      <div id="landingPriceGrid" class="mt-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-3" aria-live="polite">
        <p class="text-sm text-muted">Loading prices…</p>
      </div>
    </div>
  </section>

  <!-- MAIN CTA -->
  <section class="mx-auto max-w-5xl px-5 mt-12 sm:mt-16 mb-6">
    <div class="rounded-[1.5rem] bg-sand/70 border border-gold/20 p-8 sm:p-12 text-center">
      <h2 class="font-700 text-2xl sm:text-3xl tracking-tight">Get started with {{ config('app.name') }}</h2>
      <p class="mt-3 text-muted max-w-md mx-auto">Create your account and access your digital services in one place.</p>
      <a href="{{ route('register') }}" class="press mt-6 inline-flex items-center gap-2 rounded-full bg-pine text-cream font-600 pl-6 pr-1.5 py-1.5 hover:bg-pine-600 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">
        Create Your Account
        <span class="grid place-items-center h-8 w-8 rounded-full bg-gold text-pine"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 10h9M10 5l5 5-5 5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
      </a>
      <p class="mt-4 text-xs text-muted">
        By creating an account you agree to our
        <a href="{{ route('terms') }}" class="text-gold-deep font-600 underline underline-offset-2">Terms</a>.
      </p>
    </div>
  </section>

  <!-- ANTI-ILLEGAL-USAGE POLICY -->
  <section class="mx-auto max-w-5xl px-5 mt-6 mb-10">
    <div class="rounded-2xl border border-gold/25 bg-sand/50 p-6 sm:p-7">
      <div class="flex items-start gap-3">
        <span class="grid place-items-center h-9 w-9 shrink-0 rounded-xl bg-pine text-gold"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M12 3l7 3v5c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3Z" stroke-linejoin="round"/><path d="M9 12l2 2 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
        <div class="text-sm text-pine/80 leading-relaxed">
          <h2 class="font-700 text-pine text-base">Acceptable use</h2>
          <p class="mt-1.5">
            {{ config('app.name') }} is for lawful, personal use only. Virtual numbers are provided so you can protect your own privacy when receiving one-time messages for services and accounts that belong to you.
          </p>
          <p class="mt-2">
            You may not use {{ config('app.name') }} for fraud, impersonation, spam, resale of unauthorised goods, or to access, create, or take over accounts that you do not own or are not permitted to use. Accounts found breaking these rules are suspended, and we cooperate with lawful requests.
          </p>
          <p class="mt-2">
            Full details are in our
            <a href="{{ route('policy') }}" class="text-gold-deep font-600 underline underline-offset-2">Acceptable Use &amp; Anti-Fraud Policy</a>
            and <a href="{{ route('terms') }}" class="text-gold-deep font-600 underline underline-offset-2">Terms</a>.
          </p>
        </div>
      </div>
    </div>
  </section>
</main>

<!-- Minimal footer -->
<footer class="mt-auto border-t border-pine/5">
  <div class="mx-auto max-w-5xl px-5 py-6 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-muted">
    <p>&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
    <div class="flex items-center gap-5">
      <a href="{{ route('terms') }}" class="hover:text-pine transition-colors">Terms</a>
      <a href="{{ route('contact') }}" class="hover:text-pine transition-colors">Contact</a>
      <a href="/" class="hover:text-pine transition-colors">Home</a>
    </div>
  </div>
</footer>

<script>
  window.__PRICING_FEED = "{{ route('pricing.feed') }}";
  window.__REGISTER_URL = "{{ route('register') }}";
</script>
@verbatim
<script>
  (function () {
    const sel = document.getElementById('landingPricingCountry');
    const grid = document.getElementById('landingPriceGrid');
    const FEED = window.__PRICING_FEED, REG = window.__REGISTER_URL || '/register';
    if (!grid || !FEED) return;
    const naira = n => '₦' + Number(n).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function card(it) {
      const wrap = document.createElement('div');
      wrap.className = 'rounded-2xl bg-cream/50 border border-pine/5 p-5 flex flex-col';
      const name = document.createElement('h3');
      name.className = 'font-600 text-pine'; name.textContent = it.name;
      const row = document.createElement('div');
      row.className = 'mt-4 flex items-center justify-between';
      const price = document.createElement('span');
      price.className = 'font-700 text-pine'; price.style.fontVariantNumeric = 'tabular-nums';
      price.textContent = 'from ' + naira(it.price_ngn);
      const btn = document.createElement('a');
      btn.href = REG; btn.className = 'press inline-flex items-center rounded-full bg-gold hover:bg-gold-bright text-pine text-sm font-600 px-3.5 py-2 transition-colors'; btn.textContent = 'Get';
      row.appendChild(price); row.appendChild(btn);
      wrap.appendChild(name); wrap.appendChild(row);
      return wrap;
    }
    function render(items) {
      grid.innerHTML = '';
      if (!items || !items.length) { grid.innerHTML = '<p class="text-sm text-muted">No prices to show for this destination yet.</p>'; return; }
      items.slice(0, 6).forEach(it => grid.appendChild(card(it)));
    }
    function load(country) {
      grid.innerHTML = '<p class="text-sm text-muted">Loading prices…</p>';
      fetch(FEED + '?country=' + encodeURIComponent(country), { headers: { 'Accept': 'application/json' } })
        .then(r => r.json()).then(d => render(d.items))
        .catch(() => { grid.innerHTML = '<p class="text-sm text-muted">Could not load prices. Please try again.</p>'; });
    }
    if (sel) { sel.addEventListener('change', () => load(sel.value)); load(sel.value); }
  })();
</script>
@endverbatim
</body>
</html>
