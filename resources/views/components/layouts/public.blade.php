<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-zone="public" class="min-h-screen">
    <div class="flex min-h-screen flex-col items-center justify-center px-4 py-12" style="background: linear-gradient(180deg, var(--zone-primary-soft) 0%, #fff 55%);">
        <div class="mb-8">
            <a href="{{ route('login') }}" class="brand-mark" style="color: var(--zone-primary);">
                <img src="{{ asset('images/logo.svg') }}" alt="Logo" class="h-8 w-auto">
            </a>
        </div>

        <div class="w-full max-w-md">
            <div class="card">
                {{ $slot }}
            </div>
        </div>
    </div>
</body>
</html>
