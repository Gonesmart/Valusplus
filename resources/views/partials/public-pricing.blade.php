{{-- Self-contained public pricing widget: an image-flag country dropdown (the
     same flagcdn images the dashboard uses, since the public pages don't load
     the compiled app.js that enhances the dashboard's <select>) and a results
     grid of service cards with brand logos over a letter-avatar fallback.

     Params: $countries (Collection<string>), $selected (string),
     $limit (int, cards to show). Self-contained: safe on any standalone page.
     The "Get" button carries the chosen country + service to registration so
     the storefront is pre-selected after signup. --}}
@php
    $ppId = 'pp_'.\Illuminate\Support\Str::random(6);
    $ppCountries = $countries ?? collect();
    $ppSelected = (string) ($selected ?? '');
    $ppLimit = (int) ($limit ?? 9);
    $ppRegister = $registerUrl ?? route('register');
    $ppSelectedFlag = $ppSelected !== '' ? \App\Support\CountryFlag::url(null, $ppSelected) : null;
@endphp
<div data-public-pricing data-feed="{{ route('pricing.feed') }}" data-register="{{ $ppRegister }}" data-limit="{{ $ppLimit }}">
    <div class="max-w-xs">
        <span class="block text-sm font-600 text-pine">Destination</span>
        <div class="relative mt-1.5" data-cp id="{{ $ppId }}" data-value="{{ $ppSelected }}">
            <button type="button" data-cp-btn aria-haspopup="listbox" class="flex w-full items-center gap-2 rounded-xl border border-pine/15 bg-cream/40 px-3.5 py-2.5 text-left focus:outline-none focus:ring-2 focus:ring-gold/40">
                <img data-cp-flag src="{{ $ppSelectedFlag }}" alt="" class="h-4 w-6 shrink-0 rounded-sm object-cover ring-1 ring-pine/10" @if (! $ppSelectedFlag) style="visibility:hidden" @endif onerror="this.style.visibility='hidden'">
                <span data-cp-label class="flex-1 truncate text-pine">{{ $ppSelected !== '' ? $ppSelected : 'Select destination' }}</span>
                <svg class="h-4 w-4 shrink-0 text-muted" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 8l4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
            <div data-cp-panel class="absolute left-0 right-0 z-30 mt-1 hidden overflow-hidden rounded-xl border border-pine/10 bg-white shadow-xl">
                <div class="border-b border-pine/5 p-2">
                    <input data-cp-search type="text" placeholder="Search country…" class="w-full rounded-lg border border-pine/10 px-3 py-2 text-sm text-pine focus:outline-none focus:ring-2 focus:ring-gold/30">
                </div>
                <ul data-cp-list class="max-h-64 overflow-auto py-1" role="listbox">
                    @foreach ($ppCountries as $c)
                        @php($f = \App\Support\CountryFlag::url(null, $c))
                        <li>
                            <button type="button" data-cp-opt data-value="{{ $c }}" @if ($f) data-flag="{{ $f }}" @endif class="flex w-full items-center gap-2.5 px-3 py-2 text-left text-sm hover:bg-cream/70 @if ($c === $ppSelected) bg-cream/70 @endif">
                                <img src="{{ $f }}" alt="" loading="lazy" class="h-4 w-6 shrink-0 rounded-sm object-cover ring-1 ring-pine/10" @if (! $f) style="visibility:hidden" @endif onerror="this.style.visibility='hidden'">
                                <span class="truncate text-pine">{{ $c }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>

    <div data-cp-grid class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3" aria-live="polite">
        <p class="text-sm text-muted">Loading prices…</p>
    </div>
</div>

@once
@verbatim
<script>
  (function () {
    var naira = function (n) { return '₦' + Number(n).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };

    function initWidget(root) {
      if (root.dataset.ppInit) return; root.dataset.ppInit = '1';
      var cp = root.querySelector('[data-cp]');
      var grid = root.querySelector('[data-cp-grid]');
      var FEED = root.dataset.feed, REG = root.dataset.register || '/register';
      var LIMIT = parseInt(root.dataset.limit || '9', 10);
      if (!cp || !grid || !FEED) return;

      // ---- flag dropdown ----
      var btn = cp.querySelector('[data-cp-btn]'), panel = cp.querySelector('[data-cp-panel]'),
          label = cp.querySelector('[data-cp-label]'), flag = cp.querySelector('[data-cp-flag]'),
          search = cp.querySelector('[data-cp-search]'), opts = Array.prototype.slice.call(cp.querySelectorAll('[data-cp-opt]'));
      function openPanel() { panel.classList.remove('hidden'); if (search) { search.value = ''; filter(''); search.focus(); } }
      function closePanel() { panel.classList.add('hidden'); }
      btn.addEventListener('click', function (e) { e.stopPropagation(); panel.classList.contains('hidden') ? openPanel() : closePanel(); });
      document.addEventListener('click', function (e) { if (!cp.contains(e.target)) closePanel(); });
      function filter(q) { q = (q || '').toLowerCase(); opts.forEach(function (o) { o.parentElement.style.display = o.dataset.value.toLowerCase().indexOf(q) !== -1 ? '' : 'none'; }); }
      if (search) search.addEventListener('input', function () { filter(search.value); });
      opts.forEach(function (o) {
        o.addEventListener('click', function () {
          cp.dataset.value = o.dataset.value;
          label.textContent = o.dataset.value;
          if (flag) { if (o.dataset.flag) { flag.src = o.dataset.flag; flag.style.visibility = ''; } else { flag.style.visibility = 'hidden'; } }
          closePanel();
          load(o.dataset.value);
        });
      });

      // ---- results ----
      function card(it) {
        var wrap = document.createElement('div');
        wrap.className = 'flex items-center gap-2.5 sm:gap-3 rounded-2xl bg-white border border-pine/5 card-soft p-3.5 sm:p-4';
        var av = document.createElement('span');
        av.className = 'relative flex h-9 w-9 sm:h-10 sm:w-10 shrink-0 items-center justify-center overflow-hidden rounded-full bg-gold/15 text-sm font-700 text-gold-deep';
        av.textContent = (it.name || '?').charAt(0).toUpperCase();
        if (it.logo) {
          var img = document.createElement('img');
          img.src = it.logo; img.alt = ''; img.loading = 'lazy';
          img.className = 'absolute inset-0 h-full w-full rounded-full bg-white object-contain p-1';
          img.onerror = function () { this.remove(); };
          av.appendChild(img);
        }
        var mid = document.createElement('div'); mid.className = 'min-w-0 flex-1';
        var nm = document.createElement('p'); nm.className = 'truncate text-sm font-600 text-pine'; nm.textContent = it.name;
        var pr = document.createElement('p'); pr.className = 'truncate text-xs text-muted'; pr.textContent = 'from ' + naira(it.price_ngn);
        mid.appendChild(nm); mid.appendChild(pr);
        var a = document.createElement('a');
        var params = new URLSearchParams({ ic: cp.dataset.value, is: it.name });
        a.href = REG + (REG.indexOf('?') !== -1 ? '&' : '?') + params.toString();
        a.className = 'press shrink-0 inline-flex items-center rounded-full bg-pine text-cream text-sm font-600 px-3.5 sm:px-4 py-2 hover:bg-pine-600 transition-colors';
        a.textContent = 'Get';
        wrap.appendChild(av); wrap.appendChild(mid); wrap.appendChild(a);
        return wrap;
      }
      function render(items) {
        grid.innerHTML = '';
        if (!items || !items.length) { grid.innerHTML = '<p class="text-sm text-muted">No prices to show for this destination yet.</p>'; return; }
        items.slice(0, LIMIT).forEach(function (it) { grid.appendChild(card(it)); });
      }
      function load(country) {
        if (!country) { grid.innerHTML = ''; return; }
        grid.innerHTML = '<p class="text-sm text-muted">Loading prices…</p>';
        fetch(FEED + '?country=' + encodeURIComponent(country), { headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (d) { render(d.items); })
          .catch(function () { grid.innerHTML = '<p class="text-sm text-muted">Could not load prices. Please try again.</p>'; });
      }
      load(cp.dataset.value);
    }

    function initAll() { document.querySelectorAll('[data-public-pricing]').forEach(initWidget); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', initAll); } else { initAll(); }
  })();
</script>
@endverbatim
@endonce
