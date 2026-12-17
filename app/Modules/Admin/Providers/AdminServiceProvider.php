<?php

namespace App\Modules\Admin\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Modul Admin: pengelolaan lintas modul di subdomain admin.{domain}.
 */
class AdminServiceProvider extends ServiceProvider
{
    /**
     * Daftarkan view (layout), halaman Livewire, gate, dan route modul Admin.
     */
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'admin');
        Livewire::addNamespace('admin', viewPath: __DIR__.'/../Resources/views/pages');

        /*
         * Sementara hanya super-admin (lolos lewat Gate::before di AppServiceProvider).
         * Role admin biasa ditambahkan setelah spatie permission dipasang.
         */
        Gate::define('akses-admin', fn (User $user): bool => false);

        $this->daftarkanRoute();
    }

    /**
     * Route modul Admin. Dilewati bila route sudah di-cache.
     */
    private function daftarkanRoute(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware(['web', 'auth', 'can:akses-admin'])
            ->domain('admin.'.config('sisfo.domain'))
            ->name('admin.')
            ->group(function (): void {
                Route::livewire('/', 'admin::beranda')->name('beranda');
            });
    }
}
