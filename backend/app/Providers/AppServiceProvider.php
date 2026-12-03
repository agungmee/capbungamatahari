<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // OTP: maksimal 3 permintaan per 10 menit per nomor (PRD §9.7)
        RateLimiter::for('otp', function (Request $request) {
            $phone = preg_replace('/[^0-9+]/', '', (string) $request->input('phone'));

            return Limit::perMinutes(10, 3)->by('otp:'.$phone);
        });

        // Login / register
        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        // Checkout: mencegah spam order
        RateLimiter::for('checkout', function (Request $request) {
            $key = $request->user()?->id ?? ($request->header('X-Cart-Token') ?: $request->ip());

            return Limit::perMinute(20)->by('checkout:'.$key);
        });

        // Webhook gateway (burst wajar, tapi tetap dibatasi)
        RateLimiter::for('webhook', function (Request $request) {
            return Limit::perMinute(120)->by($request->ip());
        });
    }
}
