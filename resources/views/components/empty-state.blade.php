@props([
    'title' => 'Nothing here yet',
    'message' => 'Try adjusting your search or filter criteria',
])
<div class="empty-state">
    <div class="empty-state-icon">
        {{ $icon ?? '' }}
    </div>
    <h4 class="text-base font-semibold text-slate-900">{{ $title }}</h4>
    <p class="mt-1 text-sm text-slate-500">{{ $message }}</p>
</div>
