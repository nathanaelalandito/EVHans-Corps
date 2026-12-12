<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = mb_strtolower(trim((string) $request->input('email')));

            return Limit::perSecond(5, 30)
                ->by($email.'|'.$request->ip())
                ->after(fn ($response) => $response->getStatusCode() === 401)
                ->response(fn (Request $request, array $headers) => response()->json([
                    'message' => 'Login Terkunci, Tunggu 30 Detik Untuk Dapat Login.',
                ], 429, $headers));
        });
    }
}
