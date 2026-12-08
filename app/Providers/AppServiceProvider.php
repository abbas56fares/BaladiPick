<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\RateLimiter;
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
    public function boot(UrlGenerator $url): void
    {
        // Force HTTPS in production
        if ($this->app->environment('production')) {
            $url->forceScheme('https');
        }

        // One pagination style, in the project's own design, rather than
        // Laravel's Tailwind default.
        Paginator::defaultView('pagination.default');
        Paginator::defaultSimpleView('pagination.default');

        $this->registerRateLimiters();
    }

    /**
     * Phase 6 — abuse shields.
     *
     * Each limiter is keyed by IP, and the credential endpoints additionally by
     * the email or order being targeted, so one attacker cannot lock every
     * account out by hammering a shared counter.
     */
    private function registerRateLimiters(): void
    {
        // Password guessing is throttled inside AuthController, so that a
        // successful sign-in can clear the counter and the refusal can be a
        // field error rather than a 429 page.

        // Registration mails a code and writes a pending row. The image and the
        // `users` row both wait for step three, so this request is cheap now —
        // the limit is here to stop someone using the application as a way to
        // send mail to other people.
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(5)->by($request->ip()));

        // The registration code: six digits is a million possibilities, and the
        // row gives up after five wrong guesses anyway. This stops someone
        // churning through codes across many pending registrations at once.
        RateLimiter::for('verify-code', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));

        RateLimiter::for('demo', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // The QR and OTP endpoints are the handover credentials. Six digits is
        // a million possibilities, which a few attempts a minute never reach.
        RateLimiter::for('handover', fn (Request $request) => [
            Limit::perMinute(6)->by('handover:user:'.($request->user()?->id ?? $request->ip())),
            Limit::perMinute(10)->by('handover:order:'.$request->route('id')),
        ]);

        // Map and order polling: generous, since the live screens poll, but not
        // unbounded.
        RateLimiter::for('map-data', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->id ?? $request->ip()));
    }
}
