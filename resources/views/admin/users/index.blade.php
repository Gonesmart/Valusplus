<x-layouts.admin title="Users">
    <x-admin.page-header title="Users" subtitle="All customer accounts">
        <x-slot:icon><x-icon.users class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <!-- KPI band -->
    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.kpi label="Total Users" :value="number_format($kpiTotalUsers)" chip="all accounts" delay="0s"
            gradient="#122f29">
            <x-slot:icon><x-icon.users class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Active Users" :value="number_format($kpiActiveUsers)" chip="active" delay="0.06s"
            gradient="#2a5a4e">
            <x-slot:icon><x-icon.users class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Total Balance" :value="\App\Support\Money::ngn($toNgn($kpiTotalBalanceUsd))" chip="all wallets" delay="0.12s"
            gradient="#8c7146">
            <x-slot:icon><x-icon.money-bill class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Admins" :value="number_format($kpiAdmins)" chip="staff" delay="0.18s"
            gradient="#a38857">
            <x-slot:icon><x-icon.cog class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    @if ($kpiDeletionRequests > 0 || $activeFilter === 'deletion_requested')
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-[var(--radius-card)] bg-amber-50 px-4 py-3 ring-1 ring-amber-200">
            <span class="text-sm font-medium text-amber-800">
                {{ number_format($kpiDeletionRequests) }} account deletion {{ \Illuminate\Support\Str::plural('request', $kpiDeletionRequests) }} awaiting review
            </span>
            @if ($activeFilter === 'deletion_requested')
                <a href="{{ route('admin.users.index') }}" class="ml-auto text-sm font-semibold text-amber-800 underline">Show all users</a>
            @else
                <a href="{{ route('admin.users.index', ['filter' => 'deletion_requested']) }}" class="ml-auto text-sm font-semibold text-amber-800 underline">Review requests</a>
            @endif
        </div>
    @endif

    <x-list-card search-placeholder="Search name or email..."
        :statuses="['active' => 'Active', 'suspended' => 'Suspended', 'banned' => 'Banned']">

        @if ($users->isEmpty())
            <x-empty-state title="No users found"><x-slot:icon><x-icon.users class="h-6 w-6" /></x-slot:icon></x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Balance</th><th>Total Spent</th><th>Orders</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $u)
                            <tr>
                                <td class="table-ref-id">{{ $u->id }}</td>
                                <td class="font-medium text-slate-800">
                                    {{ $u->name }}
                                    @if ($u->deletion_requested_at)
                                        <span class="ml-1 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800 align-middle">Deletion requested</span>
                                    @endif
                                </td>
                                <td class="text-slate-600">{{ $u->email }}</td>
                                <td><span class="pill {{ $u->role->value === 'admin' ? 'pill-rose' : 'pill-slate' }}">{{ ucfirst($u->role->value) }}</span></td>
                                <td class="font-semibold text-slate-800">{{ \App\Support\Money::ngn($toNgn((float) $u->balance)) }}</td>
                                <td class="text-slate-600">{{ \App\Support\Money::ngn($toNgn((float) ($u->total_spent_usd ?? 0))) }}</td>
                                <td class="text-slate-600">{{ $u->orders_count }}</td>
                                <td><span class="pill {{ $u->status->value === 'active' ? 'pill-green' : 'pill-rose' }}">{{ ucfirst($u->status->value) }}</span></td>
                                <td class="text-right"><a href="{{ route('admin.users.show', $u) }}" class="btn-secondary">View</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-6 py-4">{{ $users->links() }}</div>
        @endif
    </x-list-card>
</x-layouts.admin>
