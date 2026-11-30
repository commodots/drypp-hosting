<?php

namespace App\Providers;

use LogicException;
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
        if (app()->environment('production')) {
            $mailer = config('mail.mailers.transactional');
            if (config('mail.default') !== 'transactional'
                || blank($mailer['host'] ?? null)
                || blank($mailer['username'] ?? null)
                || blank($mailer['password'] ?? null)
                || blank(config('mail.from.address'))
                || config('mail.from.address') === 'hello@example.com') {
                throw new LogicException('Production must configure the transactional mail provider and a verified sender.');
            }
        }
    }
}
