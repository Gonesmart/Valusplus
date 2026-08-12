@props([
    'name' => 'image',
    'label' => 'Product image',
    'required' => false,
    'current' => null,
    'id' => null,
])
@php($id = $id ?? 'image-'.\Illuminate\Support\Str::random(6))

{{-- Prominent, click-anywhere image picker with a live preview. When `required`
     is set the field reads clearly as mandatory (asterisk + "Required" pill +
     red-tinted dropzone until a file is chosen). --}}
<div data-image-upload>
    <div class="flex items-center justify-between gap-2">
        <label for="{{ $id }}" class="field-label">
            {{ $label }}@if ($required) <span class="text-rose-500">*</span>@endif
        </label>
        @if ($required && ! $current)
            <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-semibold text-rose-600" data-image-badge>Required</span>
        @endif
    </div>

    <label for="{{ $id }}"
        @class([
            'group mt-1.5 flex cursor-pointer items-center gap-4 rounded-[var(--radius-control)] border-2 border-dashed px-4 py-4 transition focus-within:border-gold focus-within:ring-2 focus-within:ring-gold/30 hover:border-gold hover:bg-gold/5',
            'border-slate-300 bg-slate-50' => ! ($required && ! $current),
            'border-rose-300 bg-rose-50/60' => $required && ! $current,
        ])>
        <span class="relative flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-[var(--radius-control)] bg-white ring-1 ring-slate-200">
            <img data-image-preview src="{{ $current ?? '' }}" alt="" @class(['h-full w-full object-cover', 'hidden' => ! $current]) />
            <span data-image-placeholder @class(['text-slate-300', 'hidden' => (bool) $current])>
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-9 w-9">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                </svg>
            </span>
        </span>
        <span class="min-w-0">
            <span class="block text-sm font-semibold text-slate-800">
                <span data-image-cta>{{ $current ? 'Replace image' : 'Upload a product image' }}</span>
            </span>
            <span class="mt-0.5 block text-xs text-slate-400">Click to choose. JPG, PNG or WebP, up to 2MB.</span>
            <span data-image-filename class="mt-1 block truncate text-xs font-medium text-pine"></span>
        </span>
    </label>

    <input id="{{ $id }}" name="{{ $name }}" type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @required($required)>
    @error($name) <p class="field-error">{{ $message }}</p> @enderror
</div>
<script>
(function () {
    var root = document.currentScript.previousElementSibling;
    if (! root) return;
    var input = root.querySelector('input[type="file"]');
    var img = root.querySelector('[data-image-preview]');
    var placeholder = root.querySelector('[data-image-placeholder]');
    var cta = root.querySelector('[data-image-cta]');
    var filename = root.querySelector('[data-image-filename]');
    var badge = root.querySelector('[data-image-badge]');
    var zone = root.querySelector('label');

    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (! file) return;
        filename.textContent = file.name;
        cta.textContent = 'Change image';
        img.src = URL.createObjectURL(file);
        img.classList.remove('hidden');
        if (placeholder) placeholder.classList.add('hidden');
        if (badge) badge.remove();
        if (zone) {
            zone.classList.remove('border-rose-300', 'bg-rose-50/60');
            zone.classList.add('border-slate-300', 'bg-slate-50');
        }
    });
})();
</script>
