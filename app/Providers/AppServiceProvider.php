<?php

namespace App\Providers;

use App\Enums\DepositStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Service;
use App\Models\Setting;
use App\Policies\OrderPolicy;
use App\Services\ProviderManager;
use App\Support\Notifications;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ProviderManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Order::class, OrderPolicy::class);

        // Support/community links: an admin-set DB Setting wins over the .env
        // fallback, so config('support.telegram') / config('support.community')
        // stay the single read path everywhere (footer, sidebar, dashboard).
        // Guarded, the settings table may not exist yet during a fresh migrate.
        try {
            config([
                'support.telegram' => Setting::get('support_telegram_url', config('support.telegram')),
                'support.community' => Setting::get('support_community_url', config('support.community')),
            ]);

            // eSIM enable flags: an admin-set DB Setting wins over the .env
            // fallback, so the whole module can be turned on/off from the
            // Settings page without editing .env. A missing Setting keeps the
            // env-based config default; a present one ('0'/'1') overrides it.
            $overrideFlag = function (string $settingKey, string $configKey): void {
                $value = Setting::get($settingKey, null);
                if ($value !== null) {
                    config([$configKey => (bool) (int) $value]);
                }
            };
            $overrideFlag('esim_enabled', 'esim.feature_enabled');
            $overrideFlag('esim_access_enabled', 'esim.esim_access.enabled');
            $overrideFlag('esim_go_enabled', 'esim.esim_go.enabled');
            $overrideFlag('marketplace_enabled', 'marketplace.feature_enabled');
        } catch (\Throwable) {
            // Keep the .env-based config defaults if Settings isn't ready.
        }

        // Per-API-key rate limiters for the public SMS API. Keyed by the
        // authenticated key (falling back to IP for unauthenticated hits), with
        // aggressive separate buckets for purchases and OTP polling.
        $by = fn (Request $request) => ($k = $request->attributes->get('api_key')) ? 'key:'.$k->id : 'ip:'.$request->ip();

        RateLimiter::for('sms-api', function (Request $request) use ($by) {
            $key = $request->attributes->get('api_key');
            $perMinute = ($key && $key->rate_limit) ? (int) $key->rate_limit : 120;

            return Limit::perMinute($perMinute)->by($by($request));
        });
        RateLimiter::for('sms-api-purchase', fn (Request $request) => Limit::perMinute(30)->by($by($request)));
        RateLimiter::for('sms-api-poll', fn (Request $request) => Limit::perMinute(60)->by($by($request)));

        // Password-reset email uses the admin-editable "password_reset" template
        // (subject + body, branded layout). Token generation/expiry stays
        // entirely Laravel's (Password broker); only the mail content changes.
        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            $url = route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);

            $data = [
                'name' => (string) ($notifiable->name ?? 'there'),
                'app_name' => (string) config('app.name'),
                'expires' => (string) config('auth.passwords.users.expire', 60),
            ];

            return (new MailMessage)
                ->subject(\App\Support\EmailTemplates::subject('password_reset', $data))
                ->view('emails.template', [
                    'body' => \App\Support\EmailTemplates::body('password_reset', $data),
                    'actionText' => \App\Support\EmailTemplates::actionText('password_reset'),
                    'actionUrl' => $url,
                ]);
        });

        // Sidebar count badges, computed once per dashboard render so every
        // page that extends the dashboard layout shows consistent counts
        // without each controller having to supply them.
        View::composer('components.layouts.dashboard', function ($view): void {
            $user = auth()->user();

            if (! $user) {
                $view->with('sidebarCounts', ['purchases' => 0, 'deposits' => 0, 'transactions' => 0, 'services' => 0]);

                return;
            }

            // History badges are "new since you last opened this section": rows
            // created after the section's seen timestamp (all rows if never
            // opened). Opening the page stamps the timestamp, so the badge
            // clears; later activity brings it back. Services stays a plain
            // catalogue-size indicator, not per-user.
            // Cached briefly per user (plain integers only). markSectionSeen()
            // busts the key so a badge still clears the instant its section opens.
            $counts = self::rememberChrome("chrome:sidebar:v2:{$user->id}", 30, function () use ($user) {
                $seen = $user->section_seen_at ?? [];
                $newSince = fn ($query, ?string $since) => $since
                    ? $query->where('created_at', '>', $since)->count()
                    : $query->count();

                return [
                    'purchases' => $newSince($user->orders(), $seen['orders'] ?? null),
                    'deposits' => $newSince($user->deposits(), $seen['deposits'] ?? null),
                    'transactions' => $newSince($user->transactions(), $seen['transactions'] ?? null),
                    'services' => Service::where('is_active', true)->count(),
                ];
            });

            $view->with('sidebarCounts', $counts);
        });

        // Topbar notification feed, shared with both the customer dashboard and
        // the admin shells. Derived live from account data (see Notifications).
        View::composer(['components.layouts.dashboard', 'components.layouts.admin'], function ($view): void {
            $user = auth()->user();
            $feed = $user ? Notifications::for($user) : ['items' => [], 'count' => 0];

            $view->with('bellItems', $feed['items'])->with('bellCount', $feed['count']);
        });

        // Admin sidebar badges (queues awaiting the admin's attention).
        View::composer('components.layouts.admin', function ($view): void {
            $counts = self::rememberChrome('chrome:admin-sidebar:v2', 30, fn () => [
                'vendorApplications' => \App\Models\VendorApplication::where('status', 'pending')->count(),
                'pendingProducts' => \App\Models\MarketplaceProduct::where('status', \App\Enums\ProductStatus::Pending)->count(),
            ]);

            $view->with('adminSidebarCounts', $counts);
        });
    }

    /**
     * Cache a small chrome payload (counts) with a hard safety net: any cache
     * failure falls back to computing it live, so caching can never take a page
     * down. Only ever store plain scalars/arrays here, never objects.
     *
     * @template T
     * @param  \Closure(): T  $callback
     * @return T
     */
    private static function rememberChrome(string $key, int $ttl, \Closure $callback)
    {
        try {
            return \Illuminate\Support\Facades\Cache::remember($key, $ttl, $callback);
        } catch (\Throwable) {
            return $callback();
        }
    }
}
