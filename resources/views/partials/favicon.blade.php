{{-- Favicon: small downscaled PNGs of the uploaded mark (the source is
     2000x2000, far too heavy to ship as a tab icon), with the SVG mark as a
     fallback if the uploads are missing. --}}
@php($icon = file_exists(public_path('Logo/favicon-64.png')) ? asset('Logo/favicon-64.png') : asset('images/valusplus-mark.svg'))
@php($apple = file_exists(public_path('Logo/favicon-180.png')) ? asset('Logo/favicon-180.png') : $icon)
<link rel="icon" type="image/png" sizes="64x64" href="{{ $icon }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ $apple }}">
