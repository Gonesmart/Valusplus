<x-layouts.dashboard title="{{ $product->name }}">
    <a href="{{ route('vendor.products.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-pine">
        <x-icon.chevron-down class="h-4 w-4 rotate-90" /> Back to products
    </a>

    @php($isDraftLike = in_array($product->status, [\App\Enums\ProductStatus::Draft, \App\Enums\ProductStatus::Rejected], true))

    {{-- Status + submit-for-review banner --}}
    @if ($isDraftLike)
        <div class="card mb-6 border-l-4 border-l-gold">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="font-semibold text-slate-900">
                        @if ($product->status === \App\Enums\ProductStatus::Rejected) Not approved, resubmit when ready @else Step 2: add accounts, then submit for review @endif
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        @if ($product->status === \App\Enums\ProductStatus::Rejected && $product->rejection_reason)
                            Reason: {{ $product->rejection_reason }}.
                        @endif
                        Add at least one account below. Your product goes live only after an admin approves it.
                        <span class="font-medium text-slate-700">{{ $availableCount }} account{{ $availableCount === 1 ? '' : 's' }} added.</span>
                    </p>
                </div>
                <form method="POST" action="{{ route('vendor.products.submit', $product) }}" class="shrink-0">
                    @csrf
                    <button type="submit" @disabled($availableCount < 1)
                        class="btn-primary w-full justify-center whitespace-nowrap disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto">
                        Submit for review
                    </button>
                </form>
            </div>
        </div>
    @elseif ($product->status === \App\Enums\ProductStatus::Pending)
        <div class="card mb-6 border-l-4 border-l-amber-400">
            <p class="font-semibold text-slate-900">Awaiting admin review</p>
            <p class="mt-1 text-sm text-slate-500">Submitted and in the queue. It goes live once an admin approves it.</p>
        </div>
    @elseif ($product->status === \App\Enums\ProductStatus::Active)
        <div class="card mb-6 border-l-4 border-l-emerald-500">
            <p class="font-semibold text-slate-900">Live on the marketplace</p>
            <p class="mt-1 text-sm text-slate-500">Customers can see and buy this product while it has available accounts.</p>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Edit product --}}
        <div class="card">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-semibold text-slate-900">Product details</h2>
                <span class="pill {{ $product->status->pill() }}">{{ $product->status->label() }}</span>
            </div>

            <form method="POST" action="{{ route('vendor.products.update', $product) }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="field-label">Name</label>
                    <input name="name" type="text" value="{{ old('name', $product->name) }}" class="field-input" required>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="field-label">Price (₦)</label>
                        <input name="price_ngn" type="number" step="0.01" min="1" value="{{ old('price_ngn', $product->price_ngn) }}" class="field-input" required>
                        @error('price_ngn') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="field-label">Visibility</label>
                        @if (in_array($product->status, [\App\Enums\ProductStatus::Active, \App\Enums\ProductStatus::Paused], true))
                            <select name="status" class="field-input">
                                <option value="active" @selected($product->status === \App\Enums\ProductStatus::Active)>Active (live)</option>
                                <option value="paused" @selected($product->status === \App\Enums\ProductStatus::Paused)>Paused (hidden)</option>
                            </select>
                        @else
                            <input type="text" value="{{ $product->status->label() }}" class="field-input" disabled>
                            <p class="mt-1 text-xs text-slate-400">Set by admin review.</p>
                        @endif
                    </div>
                </div>
                <div>
                    <label class="field-label">Description</label>
                    <textarea name="description" rows="3" class="field-input" required>{{ old('description', $product->description) }}</textarea>
                    @error('description') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">Preview link</label>
                    <input name="preview_link" type="url" value="{{ old('preview_link', $product->preview_link) }}" class="field-input">
                    @error('preview_link') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">Terms</label>
                    <textarea name="terms" rows="2" class="field-input">{{ old('terms', $product->terms) }}</textarea>
                </div>
                <div>
                    <label for="image" class="field-label">Product image</label>
                    @if ($product->image_path)
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($product->image_path) }}" alt="{{ $product->name }}" class="mb-2 h-24 w-24 rounded-[var(--radius-control)] object-cover ring-1 ring-slate-200">
                    @endif
                    <input id="image" name="image" type="file" accept="image/png,image/jpeg,image/webp" class="field-input">
                    <p class="mt-1 text-xs text-slate-400">Upload to {{ $product->image_path ? 'replace the current image' : 'add a cover image' }}. JPG, PNG or WebP, up to 2MB.</p>
                    @error('image') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex items-center justify-between gap-3">
                    <button type="submit" class="btn-secondary">Save changes</button>
                </div>
            </form>

            <form method="POST" action="{{ route('vendor.products.destroy', $product) }}" class="mt-3 border-t border-slate-100 pt-3" onsubmit="return confirm('Delete this product? This cannot be undone.');">
                @csrf @method('DELETE')
                <button type="submit" class="text-sm font-semibold text-rose-600 transition hover:text-rose-700">Delete product</button>
            </form>
        </div>

        {{-- Add account to inventory --}}
        <div class="card">
            <h2 class="text-base font-semibold text-slate-900">Add an account</h2>
            <p class="mt-1 text-sm text-slate-500">Enter the login details for one account. Credentials are encrypted and only revealed to the buyer after purchase. Add as many as you have, then submit for review.</p>
            <form method="POST" action="{{ route('vendor.products.inventory.store', $product) }}" class="mt-4 space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <input name="username" type="text" value="{{ old('username') }}" placeholder="Username" class="field-input">
                    <input name="password" type="text" value="{{ old('password') }}" placeholder="Password" class="field-input">
                    <input name="email" type="text" value="{{ old('email') }}" placeholder="Email" class="field-input">
                    <input name="email_password" type="text" value="{{ old('email_password') }}" placeholder="Email password" class="field-input">
                    <input name="auth_key" type="text" value="{{ old('auth_key') }}" placeholder="Auth / 2FA key" class="field-input">
                    <input name="account_link" type="url" value="{{ old('account_link') }}" placeholder="Account link" class="field-input">
                </div>
                @error('account_link') <p class="field-error">{{ $message }}</p> @enderror
                <label class="flex items-start gap-2 text-xs text-slate-600">
                    <input type="checkbox" name="rights_attested" value="1" class="mt-0.5 rounded border-slate-300 text-pine focus:ring-pine" required>
                    I own or am authorised to resell this account.
                </label>
                <button type="submit" class="btn-primary">Save account</button>
            </form>
        </div>
    </div>

    {{-- Inventory list (identifiers + status only; secrets never re-shown) --}}
    <div class="card mt-6">
        <div class="mb-3 flex items-center justify-between">
            <h2 class="text-base font-semibold text-slate-900">Inventory</h2>
            <span class="text-sm text-slate-500">{{ $availableCount }} available</span>
        </div>
        <div class="overflow-x-auto">
            <table class="data-table w-full">
                <thead>
                    <tr><th>#</th><th>Username / Email</th><th>Secrets</th><th>Status</th><th>Added</th></tr>
                </thead>
                <tbody>
                    @forelse ($inventory as $item)
                        <tr>
                            <td class="text-slate-400">#{{ $item->id }}</td>
                            <td class="text-sm text-slate-700">{{ $item->username ?: $item->email ?: '—' }}</td>
                            <td class="text-xs text-slate-400">{{ collect([$item->password ? 'password' : null, $item->email_password ? 'email pw' : null, $item->auth_key ? 'auth key' : null])->filter()->implode(', ') ?: '—' }}</td>
                            <td>
                                <span @class([
                                    'rounded-full px-2 py-0.5 text-[11px] font-medium',
                                    'bg-emerald-100 text-emerald-700' => $item->status->value === 'available',
                                    'bg-slate-100 text-slate-500' => $item->status->value === 'sold',
                                    'bg-rose-100 text-rose-600' => in_array($item->status->value, ['disabled', 'refunded'], true),
                                ])>{{ $item->status->label() }}</span>
                            </td>
                            <td class="text-xs text-slate-400">{{ $item->created_at->format('M j') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-sm text-slate-400">No accounts yet. Add one above.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $inventory->links() }}</div>
    </div>
</x-layouts.dashboard>
