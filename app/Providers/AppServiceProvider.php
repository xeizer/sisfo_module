<?php

namespace App\Providers;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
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
        $this->percayaiProxy();
    }

    /**
     * Percayai proxy di depan aplikasi (cloudflared → nginx), supaya IP asli
     * pengunjung dan skema https terbaca. X-Forwarded-Host sengaja tidak
     * dipercaya karena routing bergantung pada nama domain.
     */
    private function percayaiProxy(): void
    {
        TrustProxies::at(config('sisfo.proxy_tepercaya'));
        TrustProxies::withHeaders(
            Request::HEADER_X_FORWARDED_FOR |
            Request::HEADER_X_FORWARDED_PROTO |
            Request::HEADER_X_FORWARDED_PORT
        );
    }
}
