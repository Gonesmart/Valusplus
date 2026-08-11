@props([
    'label',
    'value',
    'sub' => null,
    'chip' => null,
    'gradient' => null,
    'delay' => '0s',
])
@php
    // Gradients removed: use the first solid color from any legacy gradient prop.
    $solid = ($gradient && preg_match('/#([0-9a-fA-F]{6})/', $gradient, $m)) ? '#'.$m[1] : '#122f29';
@endphp
<div class="kpi-card fade-in" style="background-color: {{ $solid }}; animation-delay: {{ $delay }};">
    <div class="relative flex items-start justify-between gap-3">
        <span class="kpi-icon">{{ $icon ?? '' }}</span>
        @if ($chip)
            <span class="kpi-chip">{{ $chip }}</span>
        @endif
    </div>
    <p class="relative mt-3 text-lg font-semibold text-white sm:mt-4 sm:text-3xl sm:font-bold">{{ $value }}</p>
    <p class="relative mt-0.5 text-xs font-medium text-white/70 sm:text-sm">{{ $label }}</p>
    @if ($sub)
        <p class="relative mt-1 truncate text-[11px] text-white/60 sm:text-xs">{{ $sub }}</p>
    @endif
</div>
