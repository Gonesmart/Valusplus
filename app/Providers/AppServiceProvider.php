<?php

namespace App\Providers;

use App\Enums\DepositStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Service;
use App\Policies\OrderPolicy;
use App\Services\ProviderManager;
use App\Support\Notifications;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Gate;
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

        // Brand the built-in ResetPassword notification as DeraAuth, no
        // provider/supplier names ever enter this flow, so there's nothing
        // to mask here, just tone. Token generation/expiry stays entirely
        // Laravel's (Password broker), only the mail's subject/body change.
        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            $app = config('app.name');
            $url = route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);

            return (new MailMessage)
                ->subject('Reset your '.$app.' password')
                ->greeting('Hello!')
                ->line('You are receiving this email because we received a password reset request for your '.$app.' account.')
                ->action('Reset Password', $url)
                ->line('This password reset link will expire in '.config('auth.passwords.users.expire').' minutes.')
                ->line('If you did not request a password reset, no further action is required.');
        });

        // Sidebar count badges, computed once per dashboard render so every
        // page that extends the dashboard layout shows consistent counts
        // without each controller having to supply them.
        View::composer('components.layouts.dashboard', function ($view): void {
            $user = auth()->user();

            $view->with('sidebarCounts', $user ? [
                'purchases' => $user->orders()->where('status', OrderStatus::Pending->value)->count(),
                'deposits' => $user->deposits()->where('status', DepositStatus::Pending->value)->count(),
                'transactions' => $user->transactions()->count(),
                'services' => Service::where('is_active', true)->count(),
            ] : ['purchases' => 0, 'deposits' => 0, 'transactions' => 0, 'services' => 0]);
        });

        // Topbar notification feed, shared with both the customer dashboard and
        // the admin shells. Derived live from account data (see Notifications).
        View::composer(['components.layouts.dashboard', 'components.layouts.admin'], function ($view): void {
            $user = auth()->user();
            $feed = $user ? Notifications::for($user) : ['items' => [], 'count' => 0];

            $view->with('bellItems', $feed['items'])->with('bellCount', $feed['count']);
        });
    }
}
