<x-layouts.admin title="Marketplace Categories">
    <x-admin.page-header title="Marketplace Categories" subtitle="The taxonomy vendors choose from">
        <x-slot:icon><x-icon.grid class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    @if (session('status'))
        <div class="fade-in mb-6 rounded-[var(--radius-card)] px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-inset ring-emerald-200" style="background:#ecfdf5;">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="fade-in mb-6 rounded-[var(--radius-card)] px-4 py-3 text-sm font-medium text-rose-800 ring-1 ring-inset ring-rose-200" style="background:#fef2f2;">{{ session('error') }}</div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="lg:col-span-1">
            <div class="accent-card">
                <h2 class="text-base font-semibold text-slate-900">Add category</h2>
                <p class="mt-1 text-sm text-slate-500">Only admins create categories. Vendors pick from the active ones.</p>
                <form method="POST" action="{{ route('admin.marketplace.categories.store') }}" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label for="name" class="field-label">Name</label>
                        <input id="name" name="name" type="text" value="{{ old('name') }}" placeholder="e.g. VPN" class="field-input" required>
                        @error('name') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="description" class="field-label">Description <span class="text-slate-400">(optional)</span></label>
                        <textarea id="description" name="description" rows="2" class="field-input">{{ old('description') }}</textarea>
                    </div>
                    <div>
                        <label for="sort_order" class="field-label">Sort order</label>
                        <input id="sort_order" name="sort_order" type="number" min="0" value="{{ old('sort_order', 0) }}" class="field-input w-28">
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300 text-pine focus:ring-pine"> Active
                    </label>
                    <button type="submit" class="btn-primary">Add category</button>
                </form>
            </div>
        </div>

        <div class="lg:col-span-2">
            <div class="card">
                <div class="overflow-x-auto">
                    <table class="data-table w-full">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Order</th>
                                <th>Active</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($categories as $category)
                                @php($cid = 'cat-'.$category->id)
                                <tr>
                                    <td>
                                        <form id="{{ $cid }}" method="POST" action="{{ route('admin.marketplace.categories.update', $category) }}">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="is_active" value="0" form="{{ $cid }}">
                                        </form>
                                        <input type="text" name="name" value="{{ $category->name }}" form="{{ $cid }}" class="field-input py-1 text-sm">
                                        <span class="mt-1 block text-[11px] text-slate-400">/{{ $category->slug }}</span>
                                    </td>
                                    <td>
                                        <input type="number" name="sort_order" min="0" value="{{ $category->sort_order }}" form="{{ $cid }}" class="field-input w-20 py-1 text-sm">
                                    </td>
                                    <td>
                                        <input type="checkbox" name="is_active" value="1" form="{{ $cid }}" @checked($category->is_active) class="rounded border-slate-300 text-pine focus:ring-pine">
                                    </td>
                                    <td class="text-right">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <button type="submit" form="{{ $cid }}" class="btn-secondary py-1 text-xs">Save</button>
                                            <form method="POST" action="{{ route('admin.marketplace.categories.destroy', $category) }}"
                                                  onsubmit="return confirm('Delete &quot;{{ $category->name }}&quot;? This cannot be undone.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-rose-600 transition hover:bg-rose-50">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-6 text-center text-sm text-slate-400">No categories yet. Add one on the left.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-layouts.admin>
