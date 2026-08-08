@php
    $announcement = \App\Models\Announcement::current();
    $dismissedVersion = session('announcement_dismissed_version');
    $show = $announcement->shouldDisplay() && $dismissedVersion !== $announcement->version;
@endphp

@if ($show)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 px-4" data-announcement-popup data-announcement-version="{{ $announcement->version }}">
        <div class="w-full max-w-md rounded-[var(--radius-card)] p-6 text-white shadow-xl" style="background-color: var(--zone-accent);">
            <div class="flex items-start justify-between gap-4">
                <h2 class="text-lg font-semibold">Announcement</h2>
                <button type="button" class="text-white/70 transition hover:text-white" data-announcement-dismiss aria-label="Dismiss">
                    <x-icon.close class="h-5 w-5" />
                </button>
            </div>

            <p class="mt-3 whitespace-pre-line text-sm text-white/90">{{ $announcement->body }}</p>

            @if ($announcement->button_1_label || $announcement->button_2_label)
                <div class="mt-5 flex flex-wrap gap-3">
                    @if ($announcement->button_1_label && $announcement->button_1_url)
                        <a href="{{ $announcement->button_1_url }}" target="_blank" rel="noopener noreferrer"
                           class="rounded-[var(--radius-control)] px-4 py-2 text-sm font-semibold text-white" style="background-color: var(--zone-primary);">
                            {{ $announcement->button_1_label }}
                        </a>
                    @endif
                    @if ($announcement->button_2_label && $announcement->button_2_url)
                        <a href="{{ $announcement->button_2_url }}" target="_blank" rel="noopener noreferrer"
                           class="rounded-[var(--radius-control)] border border-white/40 px-4 py-2 text-sm font-semibold text-white">
                            {{ $announcement->button_2_label }}
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endif
