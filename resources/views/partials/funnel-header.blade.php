{{-- Minimal header for the ad funnel (landing / login / register / legal).
     Keeps the visitor inside the funnel: the logo returns to the landing page,
     not the full homepage, and there is no marketing nav. --}}
<header class="sticky top-0 z-40 bg-cream/85 backdrop-blur border-b border-pine/5">
  <nav class="mx-auto max-w-5xl px-5 h-16 flex items-center justify-between">
    <a href="{{ route('get-started') }}" class="flex items-center" aria-label="{{ config('app.name') }}">
      <x-brand-logo img-class="h-6 w-auto sm:h-8" />
    </a>
    <a href="{{ route('get-started.login') }}" class="text-sm font-500 text-pine hover:text-gold transition-colors px-3 py-2 rounded-full focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gold">Sign In</a>
  </nav>
</header>
