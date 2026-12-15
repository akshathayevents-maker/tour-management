<?php

namespace App\Providers;

use Carbon\CarbonInterval;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->secure();

        // Links are only ever sent by an admin (invite or "Send new link"),
        // so the framework's "we received a reset request" would be wrong.
        ResetPassword::toMailUsing(function ($user, string $token) {
            $expire = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            // The platform's own super admin has no company.
            $brand = $user->company->name ?? 'Your travel workspace';

            return (new MailMessage)
                ->markdown('mail.company', ['brand' => $brand])
                ->from(config('mail.from.address'), $brand)
                ->subject($user->company ? "Choose your password for {$brand}" : 'Choose your password')
                ->greeting("Hello {$user->name},")
                ->line('Choose a password to sign in'.($user->company ? " to {$brand}" : '')." with {$user->email}.")
                ->action('Choose a password', route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]))
                ->line('This link works for '.CarbonInterval::minutes($expire)->cascade()->forHumans().' and can be used once. Ask your admin for a new one if it stops working.')
                ->line('If you did not expect this email, you can ignore it. Nothing changes.');
        });
    }

    private function secure(): void
    {
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        if ($proxies = config('app.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map(trim(...), explode(',', $proxies)));
        }

        if ($this->app->isProduction()) {
            // Error details show settings and data of every company.
            config(['app.debug' => false]);

            // Links in emails always carry our own address, whatever a visitor's request claims.
            URL::forceRootUrl(config('app.url'));

            if (str_starts_with(config('app.url'), 'https://')) {
                URL::forceScheme('https');
                config(['session.secure' => true]);
            }
        }
    }
}
