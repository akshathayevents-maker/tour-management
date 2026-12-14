<?php

namespace App\Providers;

use Carbon\CarbonInterval;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;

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
}
