<?php

namespace App\Modules\Administrasi\Providers;

use App\Modules\Administrasi\Enums\IzinAdministrasi;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Modul Administrasi: dokumen cetak (kop surat, penanda tangan, formulir) di subdomain administrasi.{domain}.
 */
class AdministrasiServiceProvider extends ServiceProvider
{
    /**
     * Daftarkan migration, view, halaman Livewire, dan route modul Administrasi.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'administrasi');
        Livewire::addNamespace('administrasi', viewPath: __DIR__.'/../Resources/views/pages');

        $this->daftarkanRoute();
    }

    /**
     * Route modul Administrasi. Dilewati bila route sudah di-cache.
     */
    private function daftarkanRoute(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware(['web', 'auth', 'can:'.IzinAdministrasi::AksesAdministrasi->value])
            ->domain('administrasi.'.config('sisfo.domain'))
            ->name('administrasi.')
            ->group(function (): void {
                Route::livewire('/', 'administrasi::beranda')->name('beranda');
                Route::livewire('/kalender', 'administrasi::kalender')->name('kalender');
                Route::livewire('/kop-surat', 'administrasi::kop-surat')->name('kop-surat');
                Route::livewire('/penanda-tangan', 'administrasi::penanda-tangan')->name('penanda-tangan');
            });
    }
}
