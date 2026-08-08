<!-- FOOTER -->
<footer class="bg-pine grain-dark text-cream">
  <div class="mx-auto max-w-6xl px-5 py-14 grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
    <div>
      <a href="/" class="flex items-center gap-2.5">
        <span class="grid place-items-center h-9 w-9 rounded-xl bg-cream/10"><svg class="h-5 w-5 text-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s-7-6.5-7-11a7 7 0 0 1 14 0c0 4.5-7 11-7 11Z" stroke-linejoin="round"/><circle cx="12" cy="10" r="2.4" fill="currentColor" stroke="none"/></svg></span>
        <span class="font-700 text-lg">Smart<span class="text-gold">Saints</span></span>
      </a>
      <p class="mt-4 text-sm text-cream/60 max-w-xs">Instant SMS verification numbers, refunded if they fail. Fast, private, fairly priced in Naira.</p>
    </div>
    <div>
      <h4 class="font-600 text-cream">Product</h4>
      <ul class="mt-4 space-y-2.5 text-sm text-cream/60">
        <li><a href="{{ url('/#services') }}" class="hover:text-gold transition-colors">Services</a></li>
        <li><a href="{{ url('/#how') }}" class="hover:text-gold transition-colors">How it works</a></li>
        <li><a href="{{ route('register') }}" class="hover:text-gold transition-colors">Get started</a></li>
        <li><a href="{{ route('login') }}" class="hover:text-gold transition-colors">Log in</a></li>
      </ul>
    </div>
    <div>
      <h4 class="font-600 text-cream">Support</h4>
      <ul class="mt-4 space-y-2.5 text-sm text-cream/60">
        <li><a href="{{ config('support.telegram') ?: '#' }}" class="hover:text-gold transition-colors">Telegram</a></li>
        <li><a href="{{ config('support.whatsapp') ?: '#' }}" class="hover:text-gold transition-colors">WhatsApp</a></li>
        <li><a href="#" class="hover:text-gold transition-colors">FAQ</a></li>
        <li><a href="#" class="hover:text-gold transition-colors">Terms</a></li>
      </ul>
    </div>
    <div>
      <h4 class="font-600 text-cream">Get the latest</h4>
      <p class="mt-4 text-sm text-cream/60">Updates on new services and prices.</p>
      <form class="mt-3 flex gap-2" onsubmit="return false">
        <input type="email" placeholder="Your email" class="min-w-0 flex-1 rounded-full bg-cream/10 border border-cream/15 px-4 py-2.5 text-sm text-cream placeholder-cream/40 focus:outline-none focus:ring-2 focus:ring-gold/40">
        <button class="rounded-full bg-gold text-pine font-600 text-sm px-4 py-2.5 hover:bg-gold-bright transition-colors">Join</button>
      </form>
    </div>
  </div>
  <div class="border-t border-cream/10">
    <div class="mx-auto max-w-6xl px-5 py-5 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-cream/50">
      <p>&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
      <p>Instant SMS verification · refunded if it fails</p>
    </div>
  </div>
</footer>
