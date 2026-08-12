{{-- TikTok Pixel. Renders only when an admin has saved a Pixel ID on the
     Settings page (Setting `tiktok_pixel_id`). The ID is validated to be
     alphanumeric, so it is safe to interpolate into the script below. --}}
@php($ttqPixelId = rescue(fn () => trim((string) \App\Models\Setting::get('tiktok_pixel_id', '')), '', false))
@if ($ttqPixelId !== '')
    <!-- TikTok Pixel Code Start -->
    <script>
    !function (w, d, t) {
      w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie","holdConsent","revokeConsent","grantConsent"],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(
    var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},ttq.load=function(e,n){var r="https://analytics.tiktok.com/i18n/pixel/events.js",o=n&&n.partner;ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=r,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};n=document.createElement("script")
    ;n.type="text/javascript",n.async=!0,n.src=r+"?sdkid="+e+"&lib="+t;e=document.getElementsByTagName("script")[0];e.parentNode.insertBefore(n,e)};

      ttq.load('{{ $ttqPixelId }}');
      ttq.page();
    }(window, document, 'ttq');
    @if (session('tiktok_track'))
      {{-- event_id is shared with the server-side Events API call so TikTok
           deduplicates the browser + server events into one conversion. --}}
      ttq.track('{{ session('tiktok_track') }}'@if (session('tiktok_event_id')), {}, { event_id: '{{ session('tiktok_event_id') }}' }@endif);
    @endif
    </script>
    <!-- TikTok Pixel Code End -->
@endif
