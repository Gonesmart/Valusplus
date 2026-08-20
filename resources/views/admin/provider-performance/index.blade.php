<x-layouts.admin title="Provider Performance">
    <x-admin.page-header title="Provider Performance" subtitle="Code-delivery quality over the last {{ $windowHours }}h · real supplier names">
        <x-slot:icon><x-icon.chart class="h-5 w-5" /></x-slot:icon>
    </x-admin.page-header>

    <div class="mb-6 flex flex-wrap items-center gap-3">
        <span class="text-sm text-slate-500">
            @if ($computedAt)
                Last calculated {{ $computedAt->diffForHumans() }} · auto-updates every {{ $refreshHours }}h
            @else
                Not calculated yet
            @endif
        </span>
        <form method="POST" action="{{ route('admin.provider-performance.refresh') }}" class="ml-auto">
            @csrf
            <button type="submit" class="btn-secondary">Recalculate now</button>
        </form>
    </div>

    <div class="mb-6 flex items-start gap-2 rounded-[var(--radius-control)] px-4 py-3 text-sm" style="background-color: var(--zone-accent-soft); color: var(--zone-accent);">
        <x-icon.chart class="h-4 w-4 shrink-0" />
        <span>
            A provider is <strong>deprioritised</strong> (used only as a backup, even when cheaper) when its success rate
            drops below {{ number_format($threshold * 100) }}% over the last {{ $windowHours }}h with at least {{ $minSample }} judged orders.
            "Failed" = expired, provider-refunded, or a customer cancel after {{ $lateMinutes }}+ minutes (a late cancel means the code never arrived).
        </span>
    </div>

    @php $pausedNames = $rows->where('paused', true)->pluck('name'); @endphp
    @if ($pausedNames->isNotEmpty())
        <div class="mb-6 flex items-start gap-2 rounded-[var(--radius-card)] bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200">
            <x-icon.close class="h-4 w-4 shrink-0" />
            <span><strong>Paused:</strong> {{ $pausedNames->implode(', ') }}. No new rentals are routed to {{ $pausedNames->count() === 1 ? 'it' : 'them' }} (in-flight orders keep polling). Resume below.</span>
        </div>
    @endif

    <div class="accent-card fade-in p-0">
        <div class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Provider</th>
                        <th>Judged</th>
                        <th>Completed</th>
                        <th>Late cancels</th>
                        <th>Expired</th>
                        <th>Provider refunds</th>
                        <th>Success rate</th>
                        <th>Routing</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr class="{{ $row['paused'] ? 'opacity-60' : '' }}">
                            <td class="font-semibold text-slate-800">{{ $row['name'] }}</td>
                            <td class="text-slate-600">{{ number_format($row['judged']) }}</td>
                            <td class="font-medium text-emerald-600">{{ number_format($row['completed']) }}</td>
                            <td class="font-medium text-rose-600">{{ number_format($row['late_cancels']) }}</td>
                            <td class="text-slate-600">{{ number_format($row['expired']) }}</td>
                            <td class="text-slate-600">{{ number_format($row['refunded']) }}</td>
                            <td>
                                @if ($row['success_rate'] === null)
                                    <span class="text-slate-400">—</span>
                                @else
                                    @php $pct = (float) $row['success_rate'] * 100; @endphp
                                    <span class="font-bold {{ $pct >= $threshold * 100 ? 'text-emerald-600' : 'text-rose-600' }}">{{ number_format($pct, 1) }}%</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-1.5">
                                    @if ($row['paused'])
                                        <span class="pill pill-slate">Paused</span>
                                    @elseif ($row['deprioritized'])
                                        <span class="pill pill-rose">Deprioritised (poor delivery)</span>
                                    @endif
                                    @foreach ($row['backup_countries'] as $country)
                                        <span class="pill pill-amber">Backup for {{ $country }}</span>
                                    @endforeach
                                    @if (! $row['paused'] && ! $row['deprioritized'] && empty($row['backup_countries']))
                                        <span class="pill pill-green">Preferred</span>
                                    @endif
                                </div>
                            </td>
                            <td class="text-right">
                                <form method="POST" action="{{ route('admin.provider-performance.toggle-pause', $row['key']) }}"
                                      @if (! $row['paused']) onsubmit="return confirm('Pause {{ $row['name'] }}? No new rentals will be routed to it until you resume.');" @endif>
                                    @csrf
                                    @if ($row['paused'])
                                        <button type="submit" class="btn-primary">Resume</button>
                                    @else
                                        <button type="submit" class="btn-secondary">Pause</button>
                                    @endif
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <p class="mt-4 text-xs text-slate-400">
        Judged orders exclude quick "changed my mind" cancels (under {{ $lateMinutes }} minutes), which aren't a delivery-quality signal.
        A deprioritised or backup provider is still used when it's the only option for a service or country.
    </p>
</x-layouts.admin>
