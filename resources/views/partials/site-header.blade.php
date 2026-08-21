<!-- NAV -->
<header class="sticky top-0 z-40 bg-cream/85 backdrop-blur border-b border-pine/5">
  <nav class="mx-auto max-w-6xl px-5 h-16 flex items-center justify-between">
    <a href="/" class="flex items-center">
      <x-brand-logo img-class="h-6 w-auto sm:h-8" />
    </a>
    <div class="hidden md:flex items-center gap-8 text-sm font-500 text-muted">
      <a href="{{ url('/#products') }}" class="hover:text-pine transition-colors">Products</a>
      <a href="{{ route('pricing') }}" class="hover:text-pine transition-colors">Pricing</a>
      <a href="{{ url('/#how') }}" class="hover:text-pine transition-colors">How it works</a>
      <a href="{{ url('/#why') }}" class="hover:text-pine transition-colors">Why us</a>
      <a href="{{ url('/#faq') }}" class="hover:text-pine transition-colors">FAQ</a>
      <a href="{{ route('contact') }}" class="hover:text-pine transition-colors">Contact</a>
    </div>
    <div class="hidden md:flex items-center gap-2.5">
      <a href="{{ route('login') }}" class="text-sm font-500 text-pine hover:text-gold transition-colors px-3 py-2">Log in</a>
      <a href="{{ route('register') }}" class="inline-flex items-center gap-1.5 text-sm font-600 text-cream bg-pine hover:bg-pine-600 transition-colors rounded-full pl-4 pr-1.5 py-1.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">
        Get started
        <span class="grid place-items-center h-7 w-7 rounded-full bg-gold text-pine"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 10h9M10 5l5 5-5 5" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
      </a>
    </div>
    <button type="button" data-mnav-toggle class="md:hidden -mr-2.5 grid place-items-center h-10 w-10 rounded-full text-pine hover:bg-pine/5 transition md:mr-0" aria-label="Open menu" aria-expanded="false">
      <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round"/></svg>
    </button>
  </nav>
  <div data-mnav class="hidden md:hidden border-t border-pine/5 bg-cream">
    <nav class="mx-auto max-w-6xl px-5 py-4 flex flex-col gap-1 text-sm font-500 text-pine">
      <a href="{{ url('/#products') }}" class="rounded-lg px-2 py-2 hover:bg-pine/5">Products</a>
      <a href="{{ route('pricing') }}" class="rounded-lg px-2 py-2 hover:bg-pine/5">Pricing</a>
      <a href="{{ url('/#how') }}" class="rounded-lg px-2 py-2 hover:bg-pine/5">How it works</a>
      <a href="{{ url('/#why') }}" class="rounded-lg px-2 py-2 hover:bg-pine/5">Why us</a>
      <a href="{{ url('/#faq') }}" class="rounded-lg px-2 py-2 hover:bg-pine/5">FAQ</a>
      <a href="{{ route('contact') }}" class="rounded-lg px-2 py-2 hover:bg-pine/5">Contact</a>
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
