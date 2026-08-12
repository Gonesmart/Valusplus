<x-layouts.admin title="Edit vendor">
    <x-admin.page-header title="Edit vendor" subtitle="{{ $vendor->user->email ?? '' }}">
        <x-slot:icon><x-icon.users class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="mx-auto max-w-xl">
        <form method="POST" action="{{ route('admin.vendors.update', $vendor) }}" class="accent-card space-y-4">
            @csrf @method('PUT')

            <div>
                <label for="display_name" class="field-label">Display name</label>
                <input id="display_name" name="display_name" type="text" value="{{ old('display_name', $vendor->display_name) }}" class="field-input" maxlength="120" required>
                @error('display_name') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="status" class="field-label">Status</label>
                    <select id="status" name="status" class="field-select" required>
                        @foreach ($statuses as $case)
                            <option value="{{ $case->value }}" @selected(old('status', $vendor->status->value) === $case->value)>{{ ucfirst($case->value) }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-slate-400">Suspend to hide their store without deleting.</p>
                </div>
                <div>
                    <label for="tier" class="field-label">Tier</label>
                    <select id="tier" name="tier" class="field-select" required>
                        @foreach ($tiers as $case)
                            <option value="{{ $case->value }}" @selected(old('tier', $vendor->tier->value) === $case->value)>{{ strtoupper($case->value) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3 text-sm text-slate-500">
                {{ $vendor->products_count }} product(s) listed.
            </div>

            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('admin.vendors.index') }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary">Save changes</button>
            </div>
        </form>
    </div>
</x-layouts.admin>
