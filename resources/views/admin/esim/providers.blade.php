<x-layouts.admin title="eSIM Providers">
    <x-admin.page-header title="eSIM Providers" subtitle="Upstream eSIM suppliers and catalogue sync">
        <x-slot:icon><x-icon.globe class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    @unless ($featureEnabled)
        <div class="card mb-6 flex items-start gap-3">
            <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-600">
                <x-icon.globe class="h-4 w-4" />
            </span>
            <div>
                <p class="text-sm font-semibold text-slate-900">The eSIM storefront is switched off</p>
                <p class="mt-1 text-xs text-slate-500">Turn on <span class="font-medium text-slate-700">"Show eSIM storefront"</span> in <a href="{{ route('admin.settings.edit') }}" class="font-medium text-pine underline">Settings</a> (and enable at least one provider) to show the "Buy eSIM" storefront to customers. You can still sync and price plans while it is off.</p>
            </div>
        </div>
    @endunless

    @if ($syncStatus)
        <div class="card mb-6 flex items-start gap-2.5 text-xs sm:text-sm">
            <span @class([
                'mt-1 inline-block h-2.5 w-2.5 shrink-0 rounded-full',
                'bg-amber-400 animate-pulse' => ($syncStatus['state'] ?? '') === 'running',
                'bg-emerald-500' => ($syncStatus['state'] ?? '') === 'done',
                'bg-rose-500' => ($syncStatus['state'] ?? '') === 'failed',
            ])></span>
            <div class="min-w-0 flex-1">
                <span class="text-slate-600">{{ $syncStatus['message'] ?? '' }}</span>
                @if (! empty($syncStatus['at']))
                    <span class="mt-0.5 block text-xs text-slate-400 sm:ml-2 sm:mt-0 sm:inline">{{ \Illuminate\Support\Carbon::parse($syncStatus['at'])->diffForHumans() }}</span>
                @endif
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        @foreach ($rows as $row)
            <div class="card">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-slate-900">{{ $row['name'] }}</h2>
                        <p class="font-mono text-xs text-slate-400">{{ $row['base_url'] }}</p>
                    </div>
                    @if ($row['enabled'])
                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-700">Enabled</span>
                    @else
                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-500">Disabled</span>
                    @endif
                </div>

                <dl class="mt-4 grid grid-cols-3 gap-3 text-center">
                    <div class="rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-2 py-3">
                        <dt class="text-[11px] text-slate-400">Balance</dt>
                        <dd class="text-sm font-semibold text-slate-800">
                            @if ($row['balance'] !== null) ${{ number_format($row['balance'], 2) }} @else , @endif
                        </dd>
                    </div>
                    <div class="rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-2 py-3">
                        <dt class="text-[11px] text-slate-400">Plans</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ number_format($row['plans']) }}</dd>
                    </div>
                    <div class="rounded-[var(--radius-control)] bg-slate-100 ring-1 ring-slate-200/70 px-2 py-3">
                        <dt class="text-[11px] text-slate-400">Active</dt>
                        <dd class="text-sm font-semibold text-slate-800">{{ number_format($row['active_plans']) }}</dd>
                    </div>
                </dl>

                @if ($row['enabled'] && $row['healthy'] === false)
                    <p class="mt-3 text-xs text-rose-600">Connection test failed, check the stored credentials in Settings.</p>
                @endif

                <form method="POST" action="{{ route('admin.esim.providers.sync') }}" class="mt-4">
                    @csrf
                    <input type="hidden" name="provider" value="{{ $row['key'] }}">
                    <button type="submit" class="btn-secondary w-full justify-center" @disabled(! $row['enabled'])>
                        Sync catalogue now
                    </button>
                </form>
            </div>
        @endforeach
    </div>
</x-layouts.admin>
