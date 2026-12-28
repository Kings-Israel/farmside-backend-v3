<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
        // Keeps the gallery sign-in form from being used to flood someone's inbox.
        RateLimiter::for('gallery-sign-in', function (Request $request) {
            $tooMany = fn () => throw ValidationException::withMessages([
                'email' => 'Too many sign-in emails requested. Please wait a few minutes and try again.',
            ]);

            return [
                Limit::perMinute(10)->by('ip:'.$request->ip())->response($tooMany),
                Limit::perMinutes(10, 3)->by('email:'.Str::lower($request->string('email')))->response($tooMany),
            ];
        });
    }
}
