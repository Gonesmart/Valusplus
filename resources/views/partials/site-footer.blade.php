<!-- FOOTER -->
<footer class="bg-pine grain-dark text-cream">
  <div class="mx-auto max-w-6xl px-5 py-14 grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
    <div>
      <a href="/" class="inline-flex items-center">
        <x-brand-logo :dark="true" img-class="h-6 w-auto sm:h-7" />
      </a>
      <p class="mt-4 text-sm text-cream/60 max-w-xs">Virtual numbers, travel eSIMs, and a vetted digital marketplace, all from one account. Fast, private, fairly priced.</p>
    </div>
    <div>
      <h4 class="font-600 text-cream">Product</h4>
      <ul class="mt-4 space-y-2.5 text-sm text-cream/60">
        <li><a href="{{ url('/#products') }}" class="hover:text-gold transition-colors">Virtual Numbers</a></li>
        <li><a href="{{ url('/#products') }}" class="hover:text-gold transition-colors">Travel eSIMs</a></li>
        <li><a href="{{ url('/#products') }}" class="hover:text-gold transition-colors">Digital Marketplace</a></li>
        <li><a href="{{ route('pricing') }}" class="hover:text-gold transition-colors">Pricing</a></li>
        <li><a href="{{ url('/#how') }}" class="hover:text-gold transition-colors">How it works</a></li>
        <li><a href="{{ route('register') }}" class="hover:text-gold transition-colors">Get started</a></li>
      </ul>
    </div>
    <div>
      <h4 class="font-600 text-cream">Support</h4>
      <ul class="mt-4 space-y-2.5 text-sm text-cream/60">
        <li><a href="{{ config('support.telegram') ?: '#' }}" @if(config('support.telegram')) target="_blank" rel="noopener noreferrer" @endif class="hover:text-gold transition-colors">Telegram support</a></li>
        <li><a href="{{ config('support.community') ?: '#' }}" @if(config('support.community')) target="_blank" rel="noopener noreferrer" @endif class="hover:text-gold transition-colors">Community</a></li>
        <li><a href="{{ route('contact') }}" class="hover:text-gold transition-colors">Contact us</a></li>
        <li><a href="{{ route('faq') }}" class="hover:text-gold transition-colors">FAQ</a></li>
        <li><a href="{{ route('terms') }}" class="hover:text-gold transition-colors">Terms</a></li>
        <li><a href="{{ route('policy') }}" class="hover:text-gold transition-colors">Anti-Fraud Policy</a></li>
      </ul>
    </div>
    <div>
      <h4 class="font-600 text-cream">Get the latest</h4>
      <p class="mt-4 text-sm text-cream/60">Updates on new services and prices.</p>
      <form method="POST" action="{{ route('newsletter.subscribe') }}" id="newsletter" class="mt-3 flex min-w-0 flex-col gap-2 sm:flex-row">
        @csrf
        <input type="email" name="email" required placeholder="Your email" class="w-full min-w-0 rounded-full bg-cream/10 border border-cream/15 px-4 py-2.5 text-sm text-cream placeholder-cream/40 focus:outline-none focus:ring-2 focus:ring-gold/40 sm:flex-1">
        <button class="shrink-0 rounded-full bg-gold text-pine font-600 text-sm px-5 py-2.5 hover:bg-gold-bright transition-colors sm:px-4">Join</button>
      </form>
      @if (session('newsletter_status'))
        <p class="mt-2 text-xs text-gold">{{ session('newsletter_status') }}</p>
      @endif
      @error('email', 'newsletter')
        <p class="mt-2 text-xs text-rose-300">{{ $message }}</p>
      @enderror
    </div>
  </div>
  <div class="border-t border-cream/10">
    <div class="mx-auto max-w-6xl px-5 py-5 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-cream/50">
      <p>&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
      <p>Virtual numbers · eSIM data · Digital marketplace</p>
    </div>
  </div>
</footer>
@if (session('newsletter_scroll'))
@verbatim
<script>
  (function () {
    const form = document.getElementById('newsletter');
    if (form) form.scrollIntoView({ behavior: 'smooth', block: 'center' });
  })();
</script>
@endverbatim
@endif
