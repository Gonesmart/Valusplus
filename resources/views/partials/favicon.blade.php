{{-- Favicon: the uploaded square mark (public/Logo/favicon.png) once present,
     otherwise the built-in SVG mark, so the tab icon is never broken. --}}
@php($favicon = file_exists(public_path('Logo/favicon.png')) ? asset('Logo/favicon.png') : asset('images/valusplus-mark.svg'))
<link rel="icon" href="{{ $favicon }}">
<link rel="apple-touch-icon" href="{{ $favicon }}">
