<x-layouts.dashboard title="Add Product">
    <div class="mx-auto max-w-2xl">
        <a href="{{ route('vendor.products.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-pine">
            <x-icon.chevron-down class="h-4 w-4 rotate-90" /> Back to products
        </a>
        <h1 class="mb-6 text-xl font-semibold text-slate-900">Add a product</h1>

        <form method="POST" action="{{ route('vendor.products.store') }}" enctype="multipart/form-data" class="card space-y-4">
            @csrf
            <div>
                <label for="name" class="field-label">Product name</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" class="field-input" required>
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="category_id" class="field-label">Category</label>
                    <select id="category_id" name="category_id" class="field-input" required>
                        <option value="">Choose a category</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}" @selected(old('category_id') == $cat->id)>{{ $cat->name }}</option>
                        @endforeach
                    </select>
                    @error('category_id') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="price_ngn" class="field-label">Price (₦)</label>
                    <input id="price_ngn" name="price_ngn" type="number" step="0.01" min="1" value="{{ old('price_ngn') }}" class="field-input" required>
                    @error('price_ngn') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <div>
                <label for="description" class="field-label">Description</label>
                <textarea id="description" name="description" rows="4" class="field-input" required>{{ old('description') }}</textarea>
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="image" class="field-label">Product image <span class="text-slate-400">(optional)</span></label>
                <input id="image" name="image" type="file" accept="image/png,image/jpeg,image/webp" class="field-input">
                <p class="mt-1 text-xs text-slate-400">A cover image for the product. JPG, PNG or WebP, up to 2MB.</p>
                @error('image') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="preview_link" class="field-label">Preview link <span class="text-slate-400">(optional)</span></label>
                <input id="preview_link" name="preview_link" type="url" value="{{ old('preview_link') }}" placeholder="https://..." class="field-input">
                <p class="mt-1 text-xs text-slate-400">A public sample/preview URL. Never put login details here.</p>
                @error('preview_link') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="terms" class="field-label">Terms / instructions <span class="text-slate-400">(optional)</span></label>
                <textarea id="terms" name="terms" rows="2" class="field-input">{{ old('terms') }}</textarea>
            </div>

            <label class="flex items-start gap-3 rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3">
                <input type="checkbox" name="rights_attested" value="1" @checked(old('rights_attested')) class="mt-0.5 rounded border-slate-300 text-pine focus:ring-pine" required>
                <span class="text-sm text-slate-700">I own, or am authorised to resell, the accounts I will list under this product, per the <a href="{{ route('policy') }}" class="font-medium text-pine underline" target="_blank" rel="noopener">Anti-Fraud Policy</a>.</span>
            </label>
            @error('rights_attested') <p class="field-error">{{ $message }}</p> @enderror

            <p class="rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-4 py-3 text-xs text-slate-500">
                Step 1 of 2. Next, you'll add the account credentials, then submit the product for admin review.
            </p>
            <button type="submit" class="btn-primary w-full justify-center">Next: add accounts</button>
        </form>
    </div>
</x-layouts.dashboard>
