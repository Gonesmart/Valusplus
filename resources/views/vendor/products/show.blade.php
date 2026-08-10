<x-layouts.dashboard title="{{ $product->name }}">
    <a href="{{ route('vendor.products.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-pine">
        <x-icon.chevron-down class="h-4 w-4 rotate-90" /> Back to products
    </a>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Edit product --}}
        <div class="card">
            <h2 class="text-base font-semibold text-slate-900">Product details</h2>
            <form method="POST" action="{{ route('vendor.products.update', $product) }}" class="mt-4 space-y-4">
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
                        <label class="field-label">Status</label>
                        <select name="status" class="field-input">
                            @foreach (['active' => 'Active', 'paused' => 'Paused', 'draft' => 'Draft'] as $v => $l)
                                <option value="{{ $v }}" @selected($product->status->value === $v)>{{ $l }}</option>
                            @endforeach
                        </select>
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
                <button type="submit" class="btn-secondary">Save changes</button>
            </form>
        </div>

        {{-- Add account to inventory --}}
        <div class="card">
            <h2 class="text-base font-semibold text-slate-900">Add an account</h2>
            <p class="mt-1 text-sm text-slate-500">Credentials are encrypted and only revealed to the buyer after purchase.</p>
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
                <button type="submit" class="btn-primary">Add account</button>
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
