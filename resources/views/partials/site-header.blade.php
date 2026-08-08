<!-- NAV -->
<header class="sticky top-0 z-40 bg-cream/85 backdrop-blur border-b border-pine/5">
  <nav class="mx-auto max-w-6xl px-5 h-16 flex items-center justify-between">
    <a href="/" class="flex items-center gap-2.5">
      <span class="grid place-items-center h-9 w-9 rounded-xl bg-pine text-cream">
        <svg class="h-5 w-5 text-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s-7-6.5-7-11a7 7 0 0 1 14 0c0 4.5-7 11-7 11Z" stroke-linejoin="round"/><circle cx="12" cy="10" r="2.4" fill="currentColor" stroke="none"/></svg>
      </span>
      <span class="font-700 text-pine text-lg tracking-tight">Smart<span class="text-gold">Saints</span></span>
    </a>
    <div class="hidden md:flex items-center gap-8 text-sm font-500 text-muted">
      <a href="{{ url('/#services') }}" class="hover:text-pine transition-colors">Services</a>
      <a href="{{ url('/#how') }}" class="hover:text-pine transition-colors">How it works</a>
      <a href="{{ url('/#why') }}" class="hover:text-pine transition-colors">Why us</a>
      <a href="{{ url('/#reviews') }}" class="hover:text-pine transition-colors">Reviews</a>
    </div>
    <div class="hidden md:flex items-center gap-2.5">
      <a href="{{ route('login') }}" class="text-sm font-500 text-pine hover:text-gold transition-colors px-3 py-2">Log in</a>
      <a href="{{ route('register') }}" class="inline-flex items-center gap-1.5 text-sm font-600 text-cream bg-pine hover:bg-pine-600 transition-colors rounded-full pl-4 pr-1.5 py-1.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">
        Get started
        <span class="grid place-items-center h-7 w-7 rounded-full bg-gold text-pine"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 10h9M10 5l5 5-5 5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
      </a>
    </div>
    <button type="button" data-mnav-toggle class="md:hidden grid place-items-center h-10 w-10 rounded-full text-pine hover:bg-pine/5 transition" aria-label="Open menu" aria-expanded="false">
      <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round"/></svg>
    </button>
  </nav>
  <div data-mnav class="hidden md:hidden border-t border-pine/5 bg-cream">
    <nav class="mx-auto max-w-6xl px-5 py-4 flex flex-col gap-1 text-sm font-500 text-pine">
      <a href="{{ url('/#services') }}" class="rounded-lg px-2 py-2 hover:bg-pine/5">Services</a>
      <a href="{{ url('/#how') }}" class="rounded-lg px-2 py-2 hover:bg-pine/5">How it works</a>
      <a href="{{ url('/#why') }}" class="rounded-lg px-2 py-2 hover:bg-pine/5">Why us</a>
      <a href="{{ url('/#reviews') }}" class="rounded-lg px-2 py-2 hover:bg-pine/5">Reviews</a>
      <div class="mt-2 flex gap-2">
        <a href="{{ route('login') }}" class="flex-1 rounded-full border border-pine/15 py-2.5 text-center text-pine">Log in</a>
        <a href="{{ route('register') }}" class="flex-1 rounded-full bg-pine py-2.5 text-center font-600 text-cream">Get started</a>
      </div>
    </nav>
  </div>
</header>
@verbatim
<script>
  (function () {
    const mnav = document.querySelector('[data-mnav]');
    const toggle = document.querySelector('[data-mnav-toggle]');
    if (toggle && mnav) {
      toggle.addEventListener('click', () => {
        const hidden = mnav.classList.toggle('hidden');
        toggle.setAttribute('aria-expanded', hidden ? 'false' : 'true');
      });
      mnav.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => mnav.classList.add('hidden')));
    }
  })();
</script>
@endverbatim
