<x-layouts.admin title="API Clients">
    <x-admin.page-header title="API Clients" subtitle="SMS API reseller keys and usage">
        <x-slot:icon><x-icon.key class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    {{-- Secret shown exactly once, right after issuing. --}}
    @if (session('new_api_key'))
        <div class="card fade-in mb-6 ring-1 ring-emerald-200">
            <div class="flex items-center gap-2">
                <x-icon.check-circle class="h-4 w-4 shrink-0 text-emerald-500" />
                <p class="text-sm font-semibold text-slate-900">New API key for {{ session('new_api_key_owner') }}</p>
            </div>
            <p class="mt-1 text-xs text-slate-500">Copy it now and hand it to the reseller. It is not stored and cannot be shown again.</p>
            <div class="mt-3 flex items-center gap-2 rounded-[var(--radius-control)] bg-pine px-3 py-2.5">
                <code class="min-w-0 flex-1 truncate font-mono text-sm text-cream" id="new-key">{{ session('new_api_key') }}</code>
                <button type="button" class="shrink-0 rounded-md bg-white/10 px-2.5 py-1 text-xs font-medium text-cream transition hover:bg-white/20" onclick="navigator.clipboard.writeText(document.getElementById('new-key').textContent).then(()=>{this.textContent='Copied';})">Copy</button>
            </div>
        </div>
    @endif

    @if (session('status') && ! session('new_api_key'))
        <div class="fade-in mb-6 rounded-[var(--radius-card)] px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-inset ring-emerald-200" style="background:#ecfdf5;">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="fade-in mb-6 rounded-[var(--radius-card)] px-4 py-3 text-sm font-medium text-rose-800 ring-1 ring-inset ring-rose-200" style="background:#fef2f2;">{{ session('error') }}</div>
    @endif

    <!-- KPI band -->
    <div class="mb-6 grid grid-cols-1 gap-5 sm:grid-cols-3">
        <x-admin.kpi label="Total Keys" :value="number_format($kpiTotal)" chip="all time" gradient="#122f29">
            <x-slot:icon><x-icon.key class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Active Keys" :value="number_format($kpiActive)" chip="live" delay="0.06s" gradient="#2a5a4e">
            <x-slot:icon><x-icon.check class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
        <x-admin.kpi label="Resellers" :value="number_format($kpiResellers)" chip="with a key" delay="0.12s" gradient="#8c7146">
            <x-slot:icon><x-icon.users class="h-5 w-5" /></x-slot:icon>
        </x-admin.kpi>
    </div>

    <!-- Issue a key for a reseller -->
    <div class="accent-card fade-in mb-6">
        <h2 class="text-base font-semibold text-slate-900">Issue a key</h2>
        <p class="mt-1 text-sm text-slate-500">Create an SMS API key on a user's behalf. Their wallet is the API balance.</p>
        <form method="POST" action="{{ route('admin.api-clients.store') }}" class="mt-4 space-y-4">
            @csrf
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="email" class="field-label">Reseller email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="reseller@example.com" class="field-input" required>
                    @error('email') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="name" class="field-label">Key name</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" placeholder="e.g. Acme Ltd production" class="field-input" required>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <div>
                <span class="field-label">Scopes</span>
                <div class="mt-1 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    @foreach ($scopes as $scope)
                        <label class="flex items-center justify-between gap-3 rounded-[var(--radius-control)] border border-slate-200 px-3 py-2 text-sm text-slate-700">
                            <code class="min-w-0 flex-1 truncate font-mono text-xs">{{ $scope }}</code>
                            <span class="switch shrink-0">
                                <input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope, old('scopes', $scopes), true))>
                                <span class="track"></span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('scopes') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn-primary">Issue key</button>
        </form>
    </div>

    <!-- All keys -->
    <div class="card">
        <form method="GET" class="mb-4">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search by owner name or email..." class="field-input sm:max-w-xs">
        </form>

        <div class="overflow-x-auto">
            <table class="data-table w-full">
                <thead>
                    <tr>
                        <th>Owner</th>
                        <th>Key</th>
                        <th>Scopes</th>
                        <th>Last used</th>
                        <th>Status</th>
                        <th class="text-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($keys as $key)
                        <tr>
                            <td>
                                <div class="font-medium text-slate-800">{{ $key->user?->name ?? '—' }}</div>
                                <div class="text-xs text-slate-400">{{ $key->user?->email }}</div>
                            </td>
                            <td class="font-mono text-xs text-slate-500">{{ $key->prefix }}…{{ $key->last_four }}</td>
                            <td class="text-xs text-slate-500">{{ implode(', ', $key->scopes ?? []) }}</td>
                            <td class="text-xs text-slate-500">{{ $key->last_used_at ? $key->last_used_at->diffForHumans() : 'never' }}</td>
                            <td>
                                @if ($key->isActive())
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-700">Active</span>
                                @else
                                    <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-medium text-rose-600">Revoked</span>
                                @endif
                            </td>
                            <td class="text-right">
                                <div class="flex items-center justify-end gap-3">
                                    @if ($key->isActive())
                                        <form method="POST" action="{{ route('admin.api-clients.revoke', $key) }}" onsubmit="return confirm('Revoke this key? Any app using it stops working immediately.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-sm font-medium text-rose-600 hover:text-rose-700">Revoke</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.api-clients.delete', $key) }}" onsubmit="return confirm('Delete this key permanently? This cannot be undone.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-sm font-medium text-slate-500 hover:text-rose-700">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-sm text-slate-400">No API keys yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $keys->links() }}</div>
    </div>
</x-layouts.admin>
