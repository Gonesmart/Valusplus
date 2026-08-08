@props([
    'name',
    'placeholder' => 'Search or select…',
    'disabled' => false,
])
{{--
    Generic searchable dropdown — vanilla JS, no library (see resources/js/app.js's
    [data-combobox] block). $slot holds the <li data-combobox-option data-value=""
    data-label=""> items; for a dynamically-populated combobox (services depend on
    the chosen country), leave $slot empty and inject <li>s into
    [data-combobox-options] via fetch — the click/search delegation is bound to the
    static wrapper, so it keeps working after the list's innerHTML is replaced.
--}}
<div class="relative" data-combobox>
    <input type="hidden" name="{{ $name }}" data-combobox-value>
    <button type="button"
            class="field-input flex w-full items-center justify-between text-left {{ $disabled ? 'cursor-not-allowed opacity-50' : '' }}"
            data-combobox-toggle @disabled($disabled)>
        <span data-combobox-label class="truncate text-slate-400">{{ $placeholder }}</span>
        <x-icon.chevron-down class="h-4 w-4 shrink-0 text-slate-400" />
    </button>
    <div class="absolute z-20 mt-1 hidden w-full overflow-hidden rounded-[var(--radius-control)] border border-slate-200 bg-white shadow-lg" data-combobox-panel>
        <div class="border-b border-slate-100 p-2">
            <input type="search" class="field-input" placeholder="Type to search…" data-combobox-search>
        </div>
        <ul class="max-h-56 overflow-y-auto py-1" data-combobox-options>
            {{ $slot }}
        </ul>
        <p class="hidden px-3 py-2 text-sm text-slate-400" data-combobox-empty>No matches.</p>
    </div>
</div>
