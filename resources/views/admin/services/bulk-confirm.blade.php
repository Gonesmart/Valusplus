<x-layouts.admin title="Confirm Bulk Change">
    <x-admin.page-header title="Confirm Bulk Change" subtitle="Nothing has been changed yet — review before applying.">
        <x-slot:icon><x-icon.shield-check class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="mx-auto max-w-xl">
        <div class="accent-card fade-in">
            <p class="text-sm text-slate-500">You are about to</p>

            <p class="mt-1 text-lg font-semibold text-slate-900">
                @if ($action === 'activate')
                    Activate {{ number_format($affectedCount) }} service(s)
                @elseif ($action === 'deactivate')
                    Deactivate {{ number_format($affectedCount) }} service(s)
                @else
                    Set markup to <span style="color: var(--zone-primary);">{{ $markupLabel }}</span>
                    on {{ number_format($affectedCount) }} service(s)
                @endif
            </p>

            <div class="mt-4 rounded-[var(--radius-control)] px-4 py-3 text-sm" style="background-color: var(--zone-primary-soft); color: var(--zone-primary);">
                @if ($selectMode === 'all_filtered')
                    <strong>Scope: ALL {{ number_format($affectedCount) }} services matching your current filters</strong> —
                    not just the current page. This applies to every service that matches, including ones on pages you haven't viewed.
                @else
                    <strong>Scope: the {{ number_format($affectedCount) }} service(s) you individually selected</strong> on the current page.
                @endif
            </div>

            @if ($action === 'markup')
                <p class="mt-3 text-xs text-slate-400">
                    Every service_pricing row under these services (every country each one sells into) will have its
                    markup and final price recomputed — this can be far more rows than the service count above.
                </p>
            @endif

            <div class="mt-6 flex items-center gap-3">
                <form method="POST" action="{{ route('admin.services.bulk.apply') }}">
                    @csrf
                    @foreach ($formFields as $key => $value)
                        @if ($key === 'service_ids' && is_array($value))
                            @foreach ($value as $id)
                                <input type="hidden" name="service_ids[]" value="{{ $id }}">
                            @endforeach
                        @else
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <button type="submit" class="btn-primary">Yes, apply this change</button>
                </form>
                <a href="{{ route('admin.services.index', request()->only(['provider', 'country_id', 'status', 'search'])) }}" class="btn-secondary">Cancel</a>
            </div>
        </div>
    </div>
</x-layouts.admin>
