<?php

namespace App\Support;

use App\Enums\DepositStatus;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Deposit;
use App\Models\Order;
use App\Models\User;

/**
 * Builds the topbar notification feed live from real account data, no separate
 * notifications table to keep in sync. Customers see their own recent activity
 * (codes received, refunds, wallet funding); admins see actionable queues
 * (deposits awaiting verification, new sign-ups, refunds to process). The
 * "count" drives the red dot: recent activity for customers, outstanding items
 * for admins.
 *
 * @phpstan-type NotificationItem array{icon: string, title: string, sub: ?string, time: ?\Illuminate\Support\Carbon, url: string}
 */
class Notifications
{
    /**
     * @return array{items: array<int, array>, count: int}
     */
    public static function for(User $user): array
    {
        $feed = $user->isAdmin() ? self::admin() : self::customer($user);

        // Unread = items newer than the user's last "mark all as read". Null
        // read-marker means everything currently in the feed is unread.
        $readAt = $user->notifications_read_at;
        $count = collect($feed)->filter(
            fn ($i) => $i['time'] && (! $readAt || $i['time']->greaterThan($readAt))
        )->count();

        return ['items' => $feed, 'count' => $count];
    }

    /** @return array<int, array> */
    private static function customer(User $user): array
    {
        $items = collect();

        $user->orders()->with('service')->whereNotNull('code')
            ->where('status', OrderStatus::Completed)->latest('updated_at')->limit(6)->get()
            ->each(fn (Order $o) => $items->push([
                'icon' => 'check-circle',
                'title' => 'Code received',
                'sub' => trim(($o->service->name ?? 'Number').' · '.$o->code),
                'time' => $o->updated_at,
                'url' => route('orders.show', $o),
            ]));

        $user->orders()->with('service')->where('status', OrderStatus::Refunded)->latest('updated_at')->limit(6)->get()
            ->each(fn (Order $o) => $items->push([
                'icon' => 'refresh',
                'title' => 'Order refunded',
                'sub' => ($o->service->name ?? 'Number').' · '.Money::ngnFromUsd((float) $o->user_price),
                'time' => $o->updated_at,
                'url' => route('orders.show', $o),
            ]));

        $user->deposits()->where('status', DepositStatus::Completed)->latest('updated_at')->limit(6)->get()
            ->each(fn (Deposit $d) => $items->push([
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
     * Admin queue notifications. Each carries the timestamp of the most recent
     * underlying event so the "new" count and mark-all-read behave correctly.
     *
     * @return array<int, array>
     */
    private static function admin(): array
    {
        $items = collect();

        $pending = Deposit::where('status', DepositStatus::Pending)->latest()->get();
        if ($pending->isNotEmpty()) {
            $items->push([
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
                'icon' => 'users',
                'title' => $newUsers->count().' new sign-up'.($newUsers->count() === 1 ? '' : 's').' today',
                'sub' => 'In the last 24 hours',
                'time' => $newUsers->first()->created_at,
                'url' => route('admin.users.index'),
            ]);
        }

        return $items->sortByDesc('time')->values()->all();
    }
}
