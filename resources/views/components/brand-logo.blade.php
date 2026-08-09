@props(['dark' => false, 'imgClass' => 'h-8 w-auto'])

{{-- The uploaded wordmark (public/Logo/logo.png) once present, else a text
     fallback so the brand is never missing. The wordmark is dark-on-transparent,
     so on a dark surface ($dark) it sits on a white chip to stay legible. --}}
@if (file_exists(public_path('Logo/logo.png')))
    <img src="{{ asset('Logo/logo.png') }}" alt="{{ config('app.name') }}"
         class="{{ $imgClass }} {{ $dark ? 'rounded-md bg-white px-2 py-1' : '' }}">
@else
    <span class="text-lg font-bold tracking-tight {{ $dark ? 'text-white' : 'text-pine' }}">Valus<span class="text-gold">plus</span></span>
@endif
