<x-layouts.dashboard title="Services">
    <x-list-card
        title="All Services"
        subtitle="Every verification service available on the platform."
        search-placeholder="Search services..."
        :statuses="['active' => 'Active', 'inactive' => 'Inactive']">
        <x-slot:icon><x-icon.cog class="h-5 w-5" style="color: var(--zone-primary);" /></x-slot:icon>

        @if ($services->isEmpty())
            <x-empty-state title="No services found">
                <x-slot:icon><x-icon.cog class="h-6 w-6" /></x-slot:icon>
            </x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Service Name</th>
                            <th>Code</th>
                            <th>TTL</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Last Updated</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($services as $service)
                            <tr>
                                <td class="table-ref-id">{{ $service->id }}</td>
                                <td class="font-medium text-slate-800">{{ $service->name }}</td>
                                <td class="font-mono text-xs">{{ $service->provider_service_code }}</td>
                                <td>10 to 20 min</td>
                                <td>
                                    @php($providerLabel = \App\Enums\Provider::displayName($service->provider))
                                    <span class="pill {{ $providerLabel === 'USA' ? 'pill-blue' : 'pill-slate' }}">{{ $providerLabel }}</span>
                                </td>
                                <td>
                                    @if ($service->is_active)
                                        <span class="pill pill-green"><x-icon.check-circle class="h-3.5 w-3.5" /> Active</span>
                                    @else
                                        <span class="pill pill-rose">Inactive</span>
                                    @endif
                                </td>
                                <td class="text-slate-500">{{ optional($service->last_synced_at ?? $service->updated_at)->format('M j, Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-6 py-4">
                {{ $services->links() }}
            </div>
        @endif
    </x-list-card>
</x-layouts.dashboard>
