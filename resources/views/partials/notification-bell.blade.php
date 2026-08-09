{{-- Topbar notification bell. Feed + count come from a view composer
     (AppServiceProvider -> App\Support\Notifications), shared by the customer
     and admin layouts. The red dot shows only when there's something new. --}}
<div class="relative" data-dropdown>
    <button type="button" class="topbar-action" data-dropdown-toggle aria-label="Notifications">
        <x-icon.bell />
        @if (($bellCount ?? 0) > 0)
            <span class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-rose-500 ring-2 ring-white"></span>
        @endif
    </button>
    <div class="dropdown-menu hidden w-80" data-dropdown-panel>
        <div class="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-2.5">
            <div class="flex items-center gap-2">
                <span class="text-sm font-semibold text-slate-900">Notifications</span>
                @if (($bellCount ?? 0) > 0)
                    <span class="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-600">{{ $bellCount }} new</span>
                @endif
            </div>
            @if (! empty($bellItems))
                <form method="POST" action="{{ route('account.notifications.read') }}">
                    @csrf
                    <button type="submit" class="text-xs font-medium text-slate-500 transition hover:text-slate-800">Mark all as read</button>
                </form>
            @endif
        </div>
        <div class="max-h-96 overflow-y-auto">
            @forelse ($bellItems ?? [] as $n)
                <a href="{{ $n['url'] }}" data-notification-key="{{ $n['key'] }}" class="flex items-start gap-3 px-4 py-3 transition hover:bg-slate-50">
                    <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-500">
                        <x-dynamic-component :component="'icon.'.$n['icon']" class="h-4 w-4" />
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-medium text-slate-800">{{ $n['title'] }}</span>
                        @if (! empty($n['sub']))
                            <span class="block truncate text-xs text-slate-500">{{ $n['sub'] }}</span>
                        @endif
                        @if (! empty($n['time']))
                            <span class="mt-0.5 block text-[11px] text-slate-400">{{ $n['time']->diffForHumans() }}</span>
                        @endif
                    </span>
                </a>
            @empty
                <div class="px-4 py-8 text-center text-sm text-slate-400">You're all caught up.</div>
            @endforelse
        </div>
    </div>
</div>
