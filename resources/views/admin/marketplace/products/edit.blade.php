<x-layouts.admin title="Edit product">
    <x-admin.page-header title="Edit product" subtitle="{{ $product->vendor->display_name ?? 'Vendor' }} · {{ $product->name }}">
        <x-slot:icon><x-icon.grid class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="mx-auto max-w-2xl">
        <form method="POST" action="{{ route('admin.marketplace.products.update', $product) }}" class="accent-card space-y-4">
            @csrf @method('PUT')

            <div>
                <label for="name" class="field-label">Name</label>
                <input id="name" name="name" type="text" value="{{ old('name', $product->name) }}" class="field-input" maxlength="150" required>
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="category_id" class="field-label">Category</label>
                    <select id="category_id" name="category_id" class="field-select" required>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((int) old('category_id', $product->category_id) === $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="price_ngn" class="field-label">Price (₦)</label>
                    <input id="price_ngn" name="price_ngn" type="number" step="1" min="1" value="{{ old('price_ngn', (int) $product->price_ngn) }}" class="field-input" required>
                    @error('price_ngn') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="status" class="field-label">Status</label>
                <select id="status" name="status" class="field-select" required>
                    @foreach (\App\Enums\ProductStatus::cases() as $case)
                        <option value="{{ $case->value }}" @selected(old('status', $product->status->value) === $case->value)>{{ $case->label() }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-400">Set to Active to make it live, or Rejected/Paused to hide it. Use the list's Approve/Reject to also email the vendor.</p>
            </div>

            <div>
                <label for="description" class="field-label">Description</label>
                <textarea id="description" name="description" rows="5" maxlength="4000" class="field-input" required>{{ old('description', $product->description) }}</textarea>
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-center justify-end gap-3">
                <a href="{{ route('admin.marketplace.products.index') }}" class="btn-secondary">Cancel</a>
                <button type="submit" class="btn-primary">Save changes</button>
            </div>
        </form>
    </div>
</x-layouts.admin>
