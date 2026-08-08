@props([
    'value',
    'textClass' => '',
    'label' => 'Copy',
])
{{--
    One-tap copyable value. Both the text and the button copy to clipboard.
    JS (app.js) handles the copy + "Copied!" feedback via [data-copyable].
--}}
<span class="copyable" data-copyable>
    <button type="button" class="copyable-text {{ $textClass }}" data-copy="{{ $value }}" title="{{ $label }}">
        {{ $slot->isEmpty() ? $value : $slot }}
    </button>
    <button type="button" class="copy-btn" data-copy="{{ $value }}" aria-label="{{ $label }}">
        <x-icon.copy class="copy-idle h-4 w-4" />
        <x-icon.check class="copy-done hidden h-4 w-4 text-emerald-500" />
    </button>
    <span class="copy-toast hidden">Copied!</span>
</span>
