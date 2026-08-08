@props([
    'label',
    'value',
    'sub' => null,
    'chip' => null,
    'gradient' => 'linear-gradient(135deg, var(--zone-primary) 0%, var(--zone-primary-dark) 100%)',
    'delay' => '0s',
])
<div class="kpi-card fade-in" style="background: {{ $gradient }}; animation-delay: {{ $delay }};">
    <div class="relative flex items-start justify-between gap-3">
        <span class="kpi-icon">{{ $icon ?? '' }}</span>
        @if ($chip)
            <span class="kpi-chip">{{ $chip }}</span>
        @endif
    </div>
    <p class="relative mt-4 text-3xl font-bold text-white">{{ $value }}</p>
    <p class="relative mt-0.5 text-sm font-medium text-white/70">{{ $label }}</p>
    @if ($sub)
        <p class="relative mt-1 truncate text-xs text-white/60">{{ $sub }}</p>
    @endif
</div>
