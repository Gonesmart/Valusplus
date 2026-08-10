<x-layouts.admin title="Vendor Applications">
    <x-admin.page-header title="Vendor Applications" subtitle="Review and approve marketplace sellers">
        <x-slot:icon><x-icon.users class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-2">
        <x-admin.kpi label="Pending Review" :value="number_format($kpiPending)" chip="awaiting" gradient="#8c7146">
            <x-slot:icon><x-icon.clock class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Approved Vendors" :value="number_format($kpiVendors)" chip="live" delay="0.06s" gradient="#122f29">
            <x-slot:icon><x-icon.users class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <div class="card">
        <form method="GET" class="mb-4">
            <select name="status" class="field-input sm:max-w-xs" onchange="this.form.submit()">
                @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $val => $label)
                    <option value="{{ $val }}" @selected($status === $val)>{{ $label }}</option>
                @endforeach
            </select>
        </form>

        @forelse ($applications as $app)
            <div class="border-t border-slate-100 py-4 first:border-t-0 first:pt-0">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-medium text-slate-800">{{ $app->display_name }}
                            <span class="ml-1 text-xs text-slate-400">{{ $app->user?->email }}</span>
                        </p>
                        <p class="mt-0.5 text-sm text-slate-600">Wants to sell: <span class="font-medium text-slate-800">{{ $app->product_type }}</span></p>
                        <p class="mt-1 text-sm text-slate-500">{{ $app->description }}</p>
                        @if ($app->links)
                            <p class="mt-1 break-all text-xs text-slate-400">Links: {{ $app->links }}</p>
                        @endif
                        <p class="mt-1 text-[11px] text-slate-400">
                            Rights attested: {{ $app->rights_attested ? 'Yes' : 'No' }} · Applied {{ $app->created_at->diffForHumans() }}
                        </p>
                    </div>

                    <div class="shrink-0">
                        @if ($app->status->value === 'pending')
                            <div class="flex items-center gap-2">
                                <form method="POST" action="{{ route('admin.vendors.approve', $app) }}">
                                    @csrf
                                    <button type="submit" class="btn-primary py-1.5 text-sm">Approve</button>
                                </form>
                                <form method="POST" action="{{ route('admin.vendors.reject', $app) }}"
                                      onsubmit="return confirm('Reject this application?')">
                                    @csrf
                                    <button type="submit" class="text-sm font-medium text-rose-600 hover:text-rose-700">Reject</button>
                                </form>
                            </div>
                        @elseif ($app->status->value === 'approved')
                            <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-700">Approved</span>
                        @else
                            <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-medium text-rose-600">Rejected</span>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <p class="py-6 text-center text-sm text-slate-400">No applications here.</p>
        @endforelse

        <div class="mt-4">{{ $applications->links() }}</div>
    </div>
</x-layouts.admin>
