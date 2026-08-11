<x-layouts.admin title="Vendors">
    <x-admin.page-header title="Vendors" subtitle="Approved seller accounts, edit or remove">
        <x-slot:icon><x-icon.users class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <x-list-card search-placeholder="Search vendor or email...">
        @if ($vendors->isEmpty())
            <x-empty-state title="No vendors yet"><x-slot:icon><x-icon.users class="h-6 w-6" /></x-slot:icon></x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr><th>Vendor</th><th>Owner</th><th>Status</th><th>Tier</th><th>Products</th><th>Joined</th><th class="text-right">Actions</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($vendors as $vendor)
                            <tr>
                                <td class="font-medium text-slate-800">{{ $vendor->display_name }}</td>
                                <td class="max-w-[12rem] truncate text-slate-600">{{ $vendor->user->email ?? '—' }}</td>
                                <td><span class="pill {{ $vendor->status === \App\Enums\VendorStatus::Active ? 'pill-green' : 'pill-slate' }}">{{ ucfirst($vendor->status->value) }}</span></td>
                                <td class="text-slate-500">{{ strtoupper($vendor->tier->value) }}</td>
                                <td class="text-slate-500">{{ $vendor->products_count }}</td>
                                <td class="text-slate-500">{{ $vendor->created_at->format('M j, Y') }}</td>
                                <td>
                                    <div class="flex items-center justify-end gap-1.5">
                                        <a href="{{ route('admin.vendors.edit', $vendor) }}" class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-200">Edit</a>
                                        <form method="POST" action="{{ route('admin.vendors.destroy', $vendor) }}" onsubmit="return confirm('Remove this vendor? Their listed products are removed and their login becomes a normal user.');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-50">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-6 py-4">{{ $vendors->links() }}</div>
        @endif
    </x-list-card>
</x-layouts.admin>
