<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Pricing — {{ config('app.name') }}</title>
<meta name="description" content="Live virtual number pricing by country on {{ config('app.name') }}. Pick a destination to see prices per number." />
@include('partials.favicon')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: { extend: {
      colors: {
        pine:  { DEFAULT: '#122f29', 700: '#173a32', 600: '#1e463c', 500: '#2a5a4e' },
        gold:  { DEFAULT: '#a38857', bright: '#b89b68', deep: '#8c7146' },
        cream: '#f1f1f0', sand: '#e9dfcc', muted: '#5b6b65',
      },
      fontFamily: { sans: ['Poppins', 'sans-serif'], mono: ['"JetBrains Mono"', 'monospace'] },
    } }
  }
</script>
<style>
  body { background: #f1f1f0; }
  html, body { overflow-x: clip; max-width: 100%; }
  .card-soft { box-shadow: 0 1px 2px rgba(18,47,41,.05), 0 18px 40px -24px rgba(18,47,41,.35); }
  .grain-dark { background-image: none; }
  .tabnum { font-variant-numeric: tabular-nums; }
</style>
@include('partials.tiktok-pixel')
@include('partials.snapchat-pixel')
</head>
<body class="font-sans text-pine antialiased selection:bg-gold/30 flex min-h-screen flex-col">

@include('partials.site-header')

<main class="flex-1">
  <section class="mx-auto max-w-4xl px-5 pt-10 sm:pt-14">
    <span class="inline-flex items-center gap-2 rounded-full bg-sand text-gold-deep px-3 py-1 text-xs font-600 uppercase tracking-wide">Pricing</span>
    <h1 class="mt-3 font-800 tracking-tight text-3xl sm:text-4xl text-pine">Virtual number pricing</h1>
    <p class="mt-3 max-w-2xl text-muted">Pick a destination to see current prices per number, shown in Naira. Prices are per number and update live; you only pay when you get one.</p>
  </section>

  <section class="mx-auto max-w-4xl px-5 py-8 sm:py-10">
    <div class="rounded-[1.5rem] bg-white border border-pine/5 card-soft p-5 sm:p-7">
      <div class="flex flex-col sm:flex-row sm:items-end gap-3 sm:gap-4">
        <label class="flex-1">
          <span class="block text-sm font-600 text-pine">Destination</span>
          <select id="countrySelect" class="mt-1.5 w-full rounded-xl border border-pine/15 bg-cream/40 px-4 py-2.5 text-pine focus:outline-none focus:ring-2 focus:ring-gold/40">
            @foreach ($countries as $country)
              <option value="{{ $country }}" @selected($country === $selectedCountry)>{{ trim(\App\Support\CountryFlag::emoji($country).' '.$country) }}</option>
            @endforeach
          </select>
        </label>
        <a href="{{ route('register') }}" class="inline-flex items-center justify-center gap-2 rounded-full bg-pine text-cream font-600 px-5 py-2.5 hover:bg-pine-600 transition-colors">Create account to buy</a>
      </div>

      <div class="mt-6 overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="text-left text-xs uppercase tracking-wide text-muted border-b border-pine/10">
              <th class="py-2.5 pr-4 font-600">Service</th>
              <th class="py-2.5 pl-4 text-right font-600">From</th>
            </tr>
          </thead>
          <tbody id="priceRows" class="divide-y divide-pine/5">
            @forelse ($items as $row)
              <tr>
                <td class="py-3 pr-4 font-500 text-pine">{{ $row['name'] }}</td>
                <td class="py-3 pl-4 text-right font-700 text-pine tabnum">from &#8358;{{ number_format($row['price_ngn'], 2) }}</td>
              </tr>
            @empty
              <tr><td colspan="2" class="py-6 text-center text-muted">No prices to show for this destination yet.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    {{-- Anti-illegal-usage notice --}}
    <div class="mt-6 rounded-2xl border border-gold/25 bg-sand/50 p-5 text-sm text-pine/80 leading-relaxed">
      <p class="font-600 text-pine">Acceptable use</p>
      <p class="mt-1.5">
        {{ config('app.name') }} virtual numbers are for lawful, personal use only, such as protecting your own privacy when receiving one-time messages for services and accounts that belong to you. They must not be used for fraud, impersonation, spam, or to access accounts you do not own. See our
        <a href="{{ route('policy') }}" class="text-gold-deep font-600 underline underline-offset-2">Acceptable Use &amp; Anti-Fraud Policy</a>.
      </p>
    </div>
  </section>
</main>

@include('partials.site-footer')

<script>window.__PRICING_FEED = "{{ $feedUrl }}";</script>
@verbatim
<script>
  (function () {
    var sel = document.getElementById('countrySelect');
    var rows = document.getElementById('priceRows');
    var FEED_URL = window.__PRICING_FEED;
    var naira = function (n) { return '₦' + Number(n).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    function render(items) {
      if (!items || !items.length) {
        rows.innerHTML = '<tr><td colspan="2" class="py-6 text-center text-muted">No prices to show for this destination yet.</td></tr>';
        return;
      }
      // Build empty rows, then fill text via textContent so a service name can
      // never inject markup.
      rows.innerHTML = items.map(function () {
        return '<tr><td class="py-3 pr-4 font-500 text-pine"></td><td class="py-3 pl-4 text-right font-700 text-pine tabnum"></td></tr>';
      }).join('');
      var trs = rows.querySelectorAll('tr');
      items.forEach(function (it, i) {
        var tds = trs[i].children;
        tds[0].textContent = it.name;
        tds[1].textContent = 'from ' + naira(it.price_ngn);
      });
    }
    if (sel && rows && FEED_URL) {
      sel.addEventListener('change', function () {
        rows.innerHTML = '<tr><td colspan="2" class="py-6 text-center text-muted">Loading prices…</td></tr>';
        fetch(FEED_URL + '?country=' + encodeURIComponent(sel.value), { headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (data) { render(data.items); })
          .catch(function () { rows.innerHTML = '<tr><td colspan="2" class="py-6 text-center text-muted">Could not load prices. Please try again.</td></tr>'; });
      });
    }
  })();
</script>
@endverbatim
</body>
</html>
