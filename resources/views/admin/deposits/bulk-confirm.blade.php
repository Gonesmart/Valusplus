<x-layouts.admin title="Confirm Bulk Delete">
    <x-admin.page-header title="Confirm Bulk Delete" subtitle="Nothing has been deleted yet, review before applying.">
        <x-slot:icon><x-icon.shield-check class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="mx-auto max-w-xl">
        <div class="accent-card fade-in">
            <p class="text-sm text-slate-500">You are about to</p>

            <p class="mt-1 text-lg font-semibold text-slate-900">
                Permanently delete <span style="color: var(--zone-primary);">{{ number_format($affectedCount) }} pending deposit(s)</span>
            </p>

            <div class="mt-4 rounded-[var(--radius-control)] px-4 py-3 text-sm" style="background-color: var(--zone-primary-soft); color: var(--zone-primary);">
                @if ($selectMode === 'all_filtered')
                    <strong>Scope: ALL {{ number_format($affectedCount) }} deposits matching your current filters</strong>, not just the current page. This applies to every deposit that matches, including ones on pages you haven't viewed.
                @else
                    <strong>Scope: the {{ number_format($affectedCount) }} deposit(s) you individually selected</strong> on the current page.
                @endif
            </div>

            <p class="mt-3 text-xs text-slate-400">
                Only deposits that are still Pending will actually be deleted, this is enforced again on the next
                step regardless of what was selected. A Completed (or refunded/partially-paid) deposit can never be
                deleted. No wallet balance or transaction ledger row is touched; a never-paid deposit has neither.
            </p>

            <div class="mt-6 flex items-center gap-3">
                <form method="POST" action="{{ route('admin.deposits.bulk.apply') }}">
                    @csrf
                    @foreach ($formFields as $key => $value)
                        @if ($key === 'deposit_ids' && is_array($value))
                            @foreach ($value as $id)
                                <input type="hidden" name="deposit_ids[]" value="{{ $id }}">
                            @endforeach
                        @else
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <button type="submit" class="btn-primary">Yes, delete permanently</button>
                </form>
                <a href="{{ route('admin.deposits.index', request()->only(['search', 'status', 'stale'])) }}" class="btn-secondary">Cancel</a>
            </div>
        </div>
    </div>
</x-layouts.admin>
