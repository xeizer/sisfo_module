<?php

namespace App\Modules\Home\Providers;

use App\Modules\Home\Http\Controllers\BerandaController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Modul Home: halaman publik sekolah di domain utama.
 */
class HomeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'home');

        $this->daftarkanRoute();
    }

    /**
     * Route modul Home. Dilewati bila route sudah di-cache.
     */
    private function daftarkanRoute(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware('web')
            ->domain(config('sisfo.domain'))
            ->group(function (): void {
                Route::get('/', BerandaController::class)->name('home');
            });
    }
}
