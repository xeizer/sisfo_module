<?php

namespace App\Modules\Saya\Providers;

use App\Modules\Saya\Console\Commands\SuperAdminCommand;
use App\Modules\Saya\Http\Controllers\KeluarController;
use App\Modules\Saya\Http\Middleware\PastikanAkunBolehDipakai;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Modul Saya: login, profil, dan ganti password di subdomain saya.{domain}.
 */
class SayaServiceProvider extends ServiceProvider
{
    /**
     * Daftarkan migration, view (layout), halaman Livewire, route, middleware, dan command modul Saya.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'saya');
        Livewire::addNamespace('saya', viewPath: __DIR__.'/../Resources/views/pages');

        $this->app->make(Router::class)->pushMiddlewareToGroup('web', PastikanAkunBolehDipakai::class);

        $this->daftarkanRoute();

        if ($this->app->runningInConsole()) {
            $this->commands([SuperAdminCommand::class]);
        }
    }

    /**
     * Route modul Saya. Dilewati bila route sudah di-cache.
     */
    private function daftarkanRoute(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware('web')
            ->domain('saya.'.config('sisfo.domain'))
            ->name('saya.')
            ->group(function (): void {
                Route::livewire('/login', 'saya::login')->middleware('guest')->name('login');

                Route::middleware('auth')->group(function (): void {
                    Route::livewire('/', 'saya::profil')->name('profil');
                    Route::livewire('/ganti-password', 'saya::ganti-password')->name('ganti-password');
                    Route::post('/keluar', KeluarController::class)->name('keluar');
                });
            });
    }
}
