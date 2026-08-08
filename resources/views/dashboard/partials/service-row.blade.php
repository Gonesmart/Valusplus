{{-- One storefront service row. $showCountry adds the country column (All Country panel). --}}
<tr data-service-row
    data-service-name="{{ strtolower($offering['service_name']) }}"
    @if ($showCountry) data-country="{{ strtolower($offering['country_iso']) }}" @endif>
    <td class="px-4 py-3">
        <div class="flex items-center gap-3">
            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-cream text-xs font-bold text-gold-deep">{{ strtoupper(mb_substr($offering['service_name'], 0, 2)) }}</span>
            <span class="truncate text-xs font-medium text-pine sm:text-sm">{{ $offering['service_name'] }}</span>
            <button type="button" class="heart-btn ml-1 h-7 w-7 shrink-0 {{ $offering['is_favorited'] ? 'is-favorited' : '' }}"
                    data-favorite-toggle="{{ $offering['service_id'] }}" aria-label="Toggle favorite">
                <x-icon.heart :filled="$offering['is_favorited']" class="h-4 w-4" />
            </button>
        </div>
    </td>
    @if ($showCountry)
        <td class="px-4 py-3 text-sm text-muted">{{ $offering['country_name'] }}</td>
    @endif
    <td class="px-4 py-3 font-mono text-sm font-semibold tabular-nums text-pine">{{ \App\Support\Money::ngn($offering['price_ngn']) }}</td>
    <td class="px-4 py-3 text-right">
        <form method="POST" action="{{ route('orders.store') }}">
            @csrf
            <input type="hidden" name="service_id" value="{{ $offering['service_id'] }}">
            <input type="hidden" name="country_id" value="{{ $offering['country_id'] }}">
            <button type="submit" class="btn-primary rounded-full px-4 text-xs sm:text-sm">Buy</button>
        </form>
    </td>
</tr>
