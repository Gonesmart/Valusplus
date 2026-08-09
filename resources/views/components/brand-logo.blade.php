@props(['dark' => false, 'imgClass' => 'h-8 w-auto'])

{{-- Brand wordmark. On dark surfaces ($dark) we use the white-on-transparent
     version (public/Logo/logo-white.png); on light surfaces the dark wordmark
     (public/Logo/logo.png). Text fallback if an asset is missing. --}}
@php($file = $dark ? 'Logo/logo-white.png' : 'Logo/logo.png')
@if (file_exists(public_path($file)))
    <img src="{{ asset($file) }}" alt="{{ config('app.name') }}" class="{{ $imgClass }}">
@else
    <span class="text-lg font-bold tracking-tight {{ $dark ? 'text-white' : 'text-pine' }}">Valus<span class="text-gold">plus</span></span>
@endif
