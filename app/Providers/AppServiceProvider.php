<?php

namespace App\Providers;

use App\Enums\DepositStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Service;
use App\Policies\OrderPolicy;
use App\Services\ProviderManager;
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

        // Brand the built-in ResetPassword notification as DeraAuth — no
        // provider/supplier names ever enter this flow, so there's nothing
        // to mask here, just tone. Token generation/expiry stays entirely
        // Laravel's (Password broker), only the mail's subject/body change.
        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            $url = route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);

            return (new MailMessage)
                ->subject('Reset your DeraAuth password')
                ->greeting('Hello!')
                ->line('You are receiving this email because we received a password reset request for your DeraAuth account.')
                ->action('Reset Password', $url)
                ->line('This password reset link will expire in '.config('auth.passwords.users.expire').' minutes.')
                ->line('If you did not request a password reset, no further action is required.');
        });

        // Sidebar count badges — computed once per dashboard render so every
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
    }
}
