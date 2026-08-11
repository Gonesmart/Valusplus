<x-layouts.admin title="Newsletter">
    <x-admin.page-header title="Newsletter Subscribers" subtitle="Footer signups for product updates">
        <x-slot:icon><x-icon.bell class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <form method="GET" class="relative w-full sm:max-w-xs">
            <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400"><x-icon.search class="h-4 w-4" /></span>
            <input type="text" name="q" value="{{ $search }}" placeholder="Search email..." class="field-input w-full pl-10">
        </form>

        <div class="flex items-center gap-3">
            <span class="text-sm text-slate-500">{{ number_format($total) }} subscriber{{ $total === 1 ? '' : 's' }}</span>
            <a href="{{ route('admin.newsletter.export') }}" class="btn-primary shrink-0">
                <x-icon.money-bill class="h-4 w-4" />
                Export CSV
            </a>
        </div>
    </div>

    <div class="accent-card">
        @if ($subscribers->isEmpty())
            <x-empty-state title="No subscribers yet">
                <x-slot:icon><x-icon.bell class="h-6 w-6" /></x-slot:icon>
                Signups from the site footer will appear here.
            </x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr><th>#</th><th>Email</th><th>Subscribed</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($subscribers as $subscriber)
                            <tr>
                                <td class="table-ref-id">{{ $subscriber->id }}</td>
                                <td class="font-medium text-slate-800">{{ $subscriber->email }}</td>
                                <td class="text-slate-500">{{ $subscriber->created_at->format('M j, Y · g:ia') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-6 py-4">{{ $subscribers->links() }}</div>
        @endif
    </div>
</x-layouts.admin>
