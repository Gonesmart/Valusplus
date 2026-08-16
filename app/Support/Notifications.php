<?php

namespace App\Support;

use App\Enums\DepositStatus;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Deposit;
use App\Models\MarketplaceProduct;
use App\Models\Order;
use App\Models\User;
use App\Models\VendorApplication;
use App\Support\ProviderBalanceAlert;

/**
 * Builds the topbar notification feed live from real account data, no separate
 * notifications table to keep in sync. Customers see their own recent activity
 * (codes received, refunds, wallet funding); admins see actionable queues
 * (deposits awaiting verification, refunds to process, new sign-ups).
 *
 * Read state is two-part: `notifications_read_at` is the bulk "mark all as
 * read" cutoff, and `read_notifications` holds the stable keys of individual
 * items the user has clicked. The feed only ever returns UNREAD items, so
 * reading one (or all) makes it disappear, like an inbox.
 *
 * @phpstan-type NotificationItem array{key: string, icon: string, title: string, sub: ?string, time: ?\Illuminate\Support\Carbon, url: string}
 */
class Notifications
{
    /**
     * @return array{items: array<int, array>, count: int}
     */
    public static function for(User $user): array
    {
        // Rebuilding the feed is the heaviest chunk of the per-page chrome (a
        // dozen+ queries). It's cached briefly per user, but ONLY as plain
        // scalars, times are cached as ISO strings and rehydrated to Carbon here.
        // Never cache the Carbon objects themselves: some cache stores hand them
        // back as incomplete objects and crash on the first method call.
        $items = array_map(function (array $i) {
            $i['time'] = ! empty($i['time']) ? \Illuminate\Support\Carbon::parse($i['time']) : null;

            return $i;
        }, self::cachedItems($user));

        $readAt = $user->notifications_read_at;
        $readKeys = $user->read_notifications ?? [];

        $unread = collect($items)->filter(fn ($i) => $i['time']
            && (! $readAt || $i['time']->greaterThan($readAt))
            && ! in_array($i['key'], $readKeys, true)
        )->values();

        return ['items' => $unread->all(), 'count' => $unread->count()];
    }

    /**
     * The feed items with `time` as an ISO string (cache-safe, no objects),
     * cached 30s per user. If the cache store ever misbehaves it silently falls
     * back to building live, so this can never take a page down.
     *
     * @return array<int, array>
     */
    private static function cachedItems(User $user): array
    {
        $build = fn () => array_map(function (array $i) {
            $i['time'] = ! empty($i['time']) ? $i['time']->toIso8601String() : null;

            return $i;
        }, $user->isAdmin() ? self::admin() : self::customer($user));

        try {
            return \Illuminate\Support\Facades\Cache::remember("chrome:notif:v2:{$user->id}", 30, $build);
        } catch (\Throwable) {
            return $build();
        }
    }

    /** @return array<int, array> */
    private static function customer(User $user): array
    {
        $items = collect();

        $user->orders()->with('service')->whereNotNull('code')
            ->where('status', OrderStatus::Completed)->latest('updated_at')->limit(6)->get()
            ->each(fn (Order $o) => $items->push([
                'key' => 'order-code-'.$o->id,
                'icon' => 'check-circle',
                'title' => 'Code received',
                'sub' => trim(($o->service->name ?? 'Number').' · '.$o->code),
                'time' => $o->updated_at,
                'url' => route('orders.show', $o),
            ]));

        $user->orders()->with('service')->where('status', OrderStatus::Refunded)->latest('updated_at')->limit(6)->get()
            ->each(fn (Order $o) => $items->push([
                'key' => 'order-refund-'.$o->id,
                'icon' => 'refresh',
                'title' => 'Order refunded',
                'sub' => ($o->service->name ?? 'Number').' · '.Money::ngnFromUsd((float) $o->user_price),
                'time' => $o->updated_at,
                'url' => route('orders.show', $o),
            ]));

        $user->deposits()->where('status', DepositStatus::Completed)->latest('updated_at')->limit(6)->get()
            ->each(fn (Deposit $d) => $items->push([
                'key' => 'deposit-'.$d->id,
                'icon' => 'wallet',
                'title' => 'Wallet funded',
                'sub' => $d->amount_ngn !== null
                    ? Money::ngn((float) $d->amount_ngn)
                    : Money::ngnFromUsd((float) $d->amount_usd),
                'time' => $d->updated_at,
                'url' => route('deposits.index'),
            ]));

        return $items->sortByDesc('time')->take(8)->values()->all();
    }

    /**
     * Admin queue notifications. The key carries the latest underlying row id
     * so a new event (e.g. another pending deposit) produces a fresh, unread
     * notification even after the previous batch was marked read.
     *
     * @return array<int, array>
     */
    private static function admin(): array
    {
        $items = collect();

        // Providers that have run out of funds (flagged when they reject a rent
        // with NO_MONEY/NO_BALANCE, cleared on the next sale). No threshold, this
        // only fires once a provider actually can't fund a sale.
        foreach (ProviderBalanceAlert::flagged() as $flag) {
            $items->push([
                'key' => 'provider-empty-'.$flag['provider'],
                'icon' => 'money-bill',
                'title' => $flag['label'].' balance is empty',
                'sub' => 'Customers can\'t buy numbers from it, top up the provider',
                'time' => $flag['since'],
                'url' => route('admin.readiness.index'),
            ]);
        }

        $pending = Deposit::where('status', DepositStatus::Pending)->latest()->get();
        if ($pending->isNotEmpty()) {
            $items->push([
                'key' => 'admin-deposits-'.$pending->first()->id,
                'icon' => 'money-bill',
                'title' => $pending->count().' deposit'.($pending->count() === 1 ? '' : 's').' awaiting verification',
                'sub' => 'Review and verify with the gateway',
                'time' => $pending->first()->created_at,
                'url' => route('admin.deposits.index'),
            ]);
        }

        $refunds = Order::where('refund_pending', true)->latest('updated_at')->get();
        if ($refunds->isNotEmpty()) {
            $items->push([
                'key' => 'admin-refunds-'.$refunds->first()->id,
                'icon' => 'refresh',
                'title' => $refunds->count().' refund'.($refunds->count() === 1 ? '' : 's').' to process',
                'sub' => 'Orders flagged for refund',
                'time' => $refunds->first()->updated_at,
                'url' => route('admin.rentals.index'),
            ]);
        }

        $newUsers = User::where('role', UserRole::User)->where('created_at', '>=', now()->subDay())->latest()->get();
        if ($newUsers->isNotEmpty()) {
            $items->push([
                'key' => 'admin-signups-'.$newUsers->first()->id,
                'icon' => 'users',
                'title' => $newUsers->count().' new sign-up'.($newUsers->count() === 1 ? '' : 's').' today',
                'sub' => 'In the last 24 hours',
                'time' => $newUsers->first()->created_at,
                'url' => route('admin.users.index'),
            ]);
        }

        // Vendors awaiting manual approval (MASTER §4, never auto-approved).
        $applications = VendorApplication::where('status', 'pending')->latest()->get();
        if ($applications->isNotEmpty()) {
            $first = $applications->first();
            $items->push([
                'key' => 'admin-vendor-apps-'.$first->id,
                'icon' => 'users',
                'title' => $applications->count().' vendor application'.($applications->count() === 1 ? '' : 's').' to review',
                'sub' => trim(($first->display_name ?? 'A user').' wants to sell'),
                'time' => $first->created_at,
                'url' => route('admin.vendors.applications'),
            ]);
        }

        // Newly listed marketplace products (informational; products go live
        // immediately). Guarded so the link is never dead when the module is off.
        if (config('marketplace.feature_enabled')) {
            $newProducts = MarketplaceProduct::with('vendor')
                ->where('created_at', '>=', now()->subDays(3))->latest()->get();
            if ($newProducts->isNotEmpty()) {
                $first = $newProducts->first();
                $items->push([
                    'key' => 'admin-new-products-'.$first->id,
                    'icon' => 'grid',
                    'title' => $newProducts->count().' new product'.($newProducts->count() === 1 ? '' : 's').' to review',
                    'sub' => trim(($first->vendor->display_name ?? 'A vendor').' · '.$first->name),
                    'time' => $first->created_at,
                    'url' => route('admin.marketplace.products.index'),
                ]);
            }
        }

        return $items->sortByDesc('time')->values()->all();
    }
}
