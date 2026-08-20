{{-- Snapchat Pixel. The ID is admin-editable on the Settings page (Setting
     `snapchat_pixel_id`), falling back to config('services.snapchat.pixel_id').
     The ID is validated to UUID characters (letters/digits/hyphens) before it's
     saved, so it is safe to interpolate below. Saving a blank ID disables it. --}}
@php($snapPixelId = rescue(fn () => trim((string) \App\Models\Setting::get('snapchat_pixel_id', config('services.snapchat.pixel_id'))), '', false))
@if ($snapPixelId !== '')
    <!-- Snap Pixel Code -->
    <script type="text/javascript">
    (function(e,t,n){if(e.snaptr)return;var a=e.snaptr=function(){a.handleRequest?a.handleRequest.apply(a,arguments):a.queue.push(arguments)};a.queue=[];var s='script';r=t.createElement(s);r.async=!0;r.src=n;var u=t.getElementsByTagName(s)[0];u.parentNode.insertBefore(r,u);})(window,document,'https://sc-static.net/scevent.min.js');

    snaptr('init', '{{ $snapPixelId }}'@auth, { 'user_email': @json(auth()->user()->email) }@endauth);

    snaptr('track', 'PAGE_VIEW');
    @if (session('snapchat_track') === 'PURCHASE')
      {{-- Fired once when a deposit is confirmed (real money in). Flashed by
           WalletController::callback so it only fires on the browser return. --}}
      snaptr('track', 'PURCHASE', {
        'currency': @json(session('snapchat_currency', 'NGN')),
        'price': {{ (float) session('snapchat_price', 0) }},
        'transaction_id': @json(session('snapchat_transaction_id', ''))
      });
    @endif
    </script>
    <!-- End Snap Pixel Code -->
@endif
