{{-- Minimal footer for the ad funnel. Links stay inside the funnel (its own
     Terms and Acceptable Use pages), never back to the full homepage. --}}
<footer class="mt-auto border-t border-pine/5">
  <div class="mx-auto max-w-5xl px-5 py-6 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-muted">
    <p>&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
    <div class="flex items-center gap-5">
      <a href="{{ route('get-started.terms') }}" class="hover:text-pine transition-colors">Terms</a>
      <a href="{{ route('get-started.policy') }}" class="hover:text-pine transition-colors">Acceptable Use</a>
      @if (config('support.telegram'))
        <a href="{{ config('support.telegram') }}" target="_blank" rel="noopener noreferrer" class="hover:text-pine transition-colors">Support</a>
      @endif
    </div>
  </div>
</footer>
