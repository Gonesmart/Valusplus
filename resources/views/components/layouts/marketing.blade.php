@props(['title' => null, 'heading' => null, 'subtitle' => null, 'updated' => null, 'funnel' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>{{ $title ? $title.' · '.config('app.name') : config('app.name') }}</title>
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
  /* Lightweight prose styling (no Tailwind typography plugin on the CDN build). */
  .prose-legal { color: #33413c; font-size: 0.95rem; line-height: 1.75; }
  .prose-legal h2 { color: #122f29; font-weight: 700; font-size: 1.15rem; margin: 2.25rem 0 0.5rem; letter-spacing: -0.01em; }
  .prose-legal h2:first-child { margin-top: 0; }
  .prose-legal h3 { color: #122f29; font-weight: 600; font-size: 1rem; margin: 1.5rem 0 0.4rem; }
  .prose-legal p { margin: 0.6rem 0; }
  .prose-legal ul { margin: 0.6rem 0; padding-left: 1.15rem; list-style: disc; }
  .prose-legal ul li { margin: 0.35rem 0; }
  .prose-legal a { color: #8c7146; font-weight: 600; text-decoration: underline; text-underline-offset: 2px; }
  .prose-legal strong { color: #122f29; font-weight: 600; }
  .prose-legal .lead { font-size: 1.05rem; color: #4a5a54; }
</style>
@include('partials.tiktok-pixel')
@include('partials.snapchat-pixel')
</head>
<body class="font-sans text-pine antialiased flex min-h-screen flex-col">

@include($funnel ? 'partials.funnel-header' : 'partials.site-header')

<main class="flex-1">
  <!-- Page hero -->
  <section class="mx-auto max-w-4xl px-5 pt-12 sm:pt-16">
    <a href="{{ $funnel ? route('get-started') : url('/') }}" class="inline-flex items-center gap-1.5 text-sm font-500 text-muted hover:text-pine transition-colors">
      <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5l-5 5 5 5" stroke-linecap="round" stroke-linejoin="round"/></svg>
      {{ $funnel ? 'Back' : 'Back to home' }}
    </a>
    <h1 class="mt-4 font-800 tracking-tight text-3xl sm:text-4xl text-pine">{{ $heading ?? $title }}</h1>
    @if ($subtitle)
      <p class="mt-3 max-w-2xl text-muted">{{ $subtitle }}</p>
    @endif
    @if ($updated)
      <p class="mt-2 text-xs uppercase tracking-wider text-gold-deep font-600">Last updated · {{ $updated }}</p>
    @endif
  </section>

  <!-- Content -->
  <section class="mx-auto max-w-3xl px-5 py-10 sm:py-12">
    <div class="rounded-[1.5rem] bg-white border border-pine/5 p-6 sm:p-10" style="box-shadow: 0 1px 2px rgba(18,47,41,.05), 0 18px 40px -24px rgba(18,47,41,.35);">
      <div class="prose-legal">
        {{ $slot }}
      </div>
    </div>
  </section>
</main>

@include($funnel ? 'partials.funnel-footer' : 'partials.site-footer')

</body>
</html>
