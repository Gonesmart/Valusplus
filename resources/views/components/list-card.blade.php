@props([
    'title' => null,
    'subtitle' => null,
    'searchPlaceholder' => 'Search...',
    'statuses' => [],
])
{{-- Shared list-page scaffold: header (title/subtitle + search + status filter + Filter button) atop a table body.
     When title is null the header is just the filter bar (admin pages supply their own rich page header). --}}
<div class="list-card">
    <div class="list-card-header {{ $title ? '' : 'justify-end' }}">
        @if ($title)
            <div>
                <h2 class="list-card-title">
                    {{ $icon ?? '' }}
                    {{ $title }}
                </h2>
                @if ($subtitle)
                    <p class="list-card-subtitle">{{ $subtitle }}</p>
                @endif
            </div>
        @endif

        <form method="GET" class="flex flex-wrap items-center gap-2">
            <div class="relative">
                {{-- Icon positioning lives on this span (a real element) rather than on the
                     icon's attributes — the shared icon component hardcodes its own class and
                     drops passed classes, so absolute-positioning them directly is ignored. --}}
                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
                    <x-icon.search class="h-4 w-4" />
                </span>
                <input type="search" name="search" value="{{ request('search') }}"
                       placeholder="{{ $searchPlaceholder }}" class="field-input pl-9 sm:w-56">
            </div>
            {{-- Optional extra filter controls (e.g. provider/country selects) —
                 additive only; callers that don't pass this slot are unaffected. --}}
            {{ $filters ?? '' }}
            @if (count($statuses))
                <select name="status" class="field-select sm:w-40">
                    <option value="">All Statuses</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
            @endif
            <button type="submit" class="btn-primary">
                <x-icon.search class="h-4 w-4" />
                Filter
            </button>
        </form>
    </div>

    {{ $slot }}
</div>
