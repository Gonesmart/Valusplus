<x-layouts.admin title="Products">
    <x-admin.page-header title="Products" subtitle="Approve, reject, edit or remove vendor products">
        <x-slot:icon><x-icon.grid class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    @if ($pendingCount > 0)
        <div class="fade-in mb-6 flex items-center gap-3 rounded-[var(--radius-card)] px-4 py-3 ring-1 ring-inset ring-amber-200 sm:px-5" style="background:#fffbeb;">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[var(--radius-control)] text-white" style="background:#f59e0b;"><x-icon.grid class="h-4 w-4" /></span>
            <p class="text-sm font-semibold text-amber-900">{{ $pendingCount }} product{{ $pendingCount === 1 ? '' : 's' }} awaiting review</p>
        </div>
    @endif

    <x-list-card search-placeholder="Search product name..."
        :statuses="['pending' => 'Pending', 'active' => 'Active', 'rejected' => 'Rejected', 'paused' => 'Paused', 'draft' => 'Draft']">

        @if ($products->isEmpty())
            <x-empty-state title="No products found"><x-slot:icon><x-icon.grid class="h-6 w-6" /></x-slot:icon></x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr><th>Product</th><th>Vendor</th><th>Category</th><th>Price</th><th>Status</th><th>Listed</th><th class="text-right">Actions</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            <tr>
                                <td class="max-w-[14rem] truncate font-medium text-slate-800">{{ $product->name }}</td>
                                <td class="max-w-[10rem] truncate text-slate-600">{{ $product->vendor->display_name ?? '—' }}</td>
                                <td class="text-slate-500">{{ $product->category->name ?? '—' }}</td>
                                <td class="font-semibold text-slate-800">{{ \App\Support\Money::ngn((float) $product->price_ngn) }}</td>
                                <td><span class="pill {{ $product->status->pill() }}">{{ $product->status->label() }}</span></td>
                                <td class="text-slate-500">{{ $product->created_at->format('M j, g:ia') }}</td>
                                <td>
                                    <div class="flex flex-wrap items-center justify-end gap-1.5">
                                        @if ($product->status === \App\Enums\ProductStatus::Pending)
                                            <form method="POST" action="{{ route('admin.marketplace.products.approve', $product) }}">
                                                @csrf
                                                <button type="submit" class="rounded-full bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-700">Approve</button>
                                            </form>
                                            <button type="button" class="rounded-full bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-rose-700" data-reject-toggle="{{ $product->id }}">Reject</button>
                                        @endif
                                        <a href="{{ route('admin.marketplace.products.edit', $product) }}" class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-200">Edit</a>
                                        <form method="POST" action="{{ route('admin.marketplace.products.destroy', $product) }}" onsubmit="return confirm('Delete this product? This cannot be undone.');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-50">Delete</button>
                                        </form>
                                    </div>
                                    @if ($product->status === \App\Enums\ProductStatus::Pending)
                                        <form method="POST" action="{{ route('admin.marketplace.products.reject', $product) }}" class="mt-2 hidden" data-reject-form="{{ $product->id }}">
                                            @csrf
                                            <div class="flex items-center justify-end gap-2">
                                                <input type="text" name="reason" maxlength="1000" placeholder="Reason (emailed to vendor)" class="field-input w-56 text-xs">
                                                <button type="submit" class="rounded-full bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white">Confirm reject</button>
                                            </div>
                                        </form>
                                    @endif
                                    @if ($product->status === \App\Enums\ProductStatus::Rejected && $product->rejection_reason)
                                        <p class="mt-1 text-right text-xs text-rose-500">Rejected: {{ $product->rejection_reason }}</p>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-6 py-4">{{ $products->links() }}</div>
        @endif
    </x-list-card>

    @verbatim
    <script>
        document.querySelectorAll('[data-reject-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var form = document.querySelector('[data-reject-form="' + btn.getAttribute('data-reject-toggle') + '"]');
                if (form) form.classList.toggle('hidden');
            });
        });
    </script>
    @endverbatim
</x-layouts.admin>
