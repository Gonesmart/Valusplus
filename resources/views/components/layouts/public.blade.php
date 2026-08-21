@props(['title' => null, 'funnel' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>{{ $title ?? config('app.name') }}</title>
@include('partials.favicon')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = {
    theme: {
      extend: {
        colors: {
          pine:  { DEFAULT: '#122f29', 700: '#173a32', 600: '#1e463c', 500: '#2a5a4e' },
          gold:  { DEFAULT: '#a38857', bright: '#b89b68', deep: '#8c7146' },
          cream: '#f1f1f0',
          sand:  '#e9dfcc',
          muted: '#5b6b65',
        },
        fontFamily: {
          sans: ['Poppins', 'sans-serif'],
          mono: ['"JetBrains Mono"', 'monospace'],
        },
      }
    }
  }
</script>
<style>
  body { background: #f1f1f0; }
  html, body { overflow-x: clip; max-width: 100%; }
  .grain-dark { background-image: none; }
  /* form + card styles for the auth pages (matches the compiled app) */
  :root { --zone-primary:#122f29; --zone-accent:#a38857; }
  .card { border-radius: 1rem; background:#fff; padding:1.5rem; box-shadow: 0 1px 2px rgba(18,47,41,.05), 0 18px 40px -24px rgba(18,47,41,.35); }
  .field-label { display:block; margin-bottom:.375rem; font-size:.875rem; font-weight:500; color:#334155; }
  .field-input { display:block; width:100%; border-radius:.75rem; border:1px solid #cbd5e1; background:#fff; padding:.625rem .875rem; font-size:.875rem; color:#0f172a; outline:none; transition:border-color .15s, box-shadow .15s; }
  .field-input:focus { border-color:#a38857; box-shadow:0 0 0 3px rgba(163,136,87,.25); }
  .field-error { margin-top:.375rem; font-size:.875rem; color:#e11d48; }
  .btn-primary { display:inline-flex; align-items:center; justify-content:center; gap:.5rem; border-radius:9999px; background:#122f29; color:#f1f1f0; padding:.6rem 1rem; font-size:.875rem; font-weight:600; transition:background .15s; border:none; cursor:pointer; }
  .btn-primary:hover { background:#1e463c; }
</style>
@include('partials.tiktok-pixel')
@include('partials.snapchat-pixel')
</head>
<body class="font-sans text-pine antialiased min-h-screen flex flex-col">

@include($funnel ? 'partials.funnel-header' : 'partials.site-header')

<main class="flex-1 flex items-center justify-center px-4 py-14">
  <div class="w-full max-w-md">
    <div class="card">
      {{ $slot }}
    </div>
  </div>
</main>

@include($funnel ? 'partials.funnel-footer' : 'partials.site-footer')

<script>
  // Show/hide password toggle (delegated; works for any password-input field).
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-toggle-password]');
    if (!btn) return;
    var input = document.getElementById(btn.getAttribute('data-toggle-password'));
    if (!input) return;
    var reveal = input.type === 'password';
    input.type = reveal ? 'text' : 'password';
    btn.setAttribute('aria-pressed', reveal ? 'true' : 'false');
    btn.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
    var eye = btn.querySelector('.pw-eye'), off = btn.querySelector('.pw-eye-off');
    if (eye && off) { eye.style.display = reveal ? 'none' : ''; off.style.display = reveal ? '' : 'none'; }
  });
</script>

</body>
</html>
