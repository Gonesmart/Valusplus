{{-- One storefront service row. $showCountry adds the country column (All Country panel). --}}
<tr data-service-row
    data-service-name="{{ strtolower($offering['service_name']) }}"
    @if ($showCountry) data-country="{{ strtolower($offering['country_iso']) }}" @endif>
    <td class="px-4 py-3">
        <div class="flex items-center gap-2">
            <button type="button" class="heart-btn {{ $offering['is_favorited'] ? 'is-favorited' : '' }}"
                    data-favorite-toggle="{{ $offering['service_id'] }}" aria-label="Toggle favorite">
                <x-icon.heart :filled="$offering['is_favorited']" class="h-4 w-4" />
            </button>
            <span class="font-medium text-slate-800 text-xs sm:text-sm">{{ $offering['service_name'] }}</span>
        </div>
    </td>
    @if ($showCountry)
        <td class="px-4 py-3 text-slate-600">{{ $offering['country_name'] }}</td>
    @endif
    <td class="px-4 py-3 font-semibold text-slate-700">{{ \App\Support\Money::ngn($offering['price_ngn']) }}</td>
    <td class="px-4 py-3 text-right">
        <form method="POST" action="{{ route('orders.store') }}">
            @csrf
            <input type="hidden" name="service_id" value="{{ $offering['service_id'] }}">
            <input type="hidden" name="country_id" value="{{ $offering['country_id'] }}">
            <button type="submit" class="btn-primary text-xs sm:text-sm">Buy</button>
        </form>
    </td>
</tr>
