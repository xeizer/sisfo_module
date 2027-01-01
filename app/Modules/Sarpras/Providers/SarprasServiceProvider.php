<?php

namespace App\Modules\Sarpras\Providers;

use App\Modules\Sarpras\Enums\IzinSarpras;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Modul Sarpras: inventaris barang (pengadaan, unit berkode, kategori, lokasi, impor Excel) di subdomain sarpras.{domain}.
 */
class SarprasServiceProvider extends ServiceProvider
{
    /**
     * Daftarkan migration, view, halaman Livewire, dan route modul Sarpras.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'sarpras');
        Livewire::addNamespace('sarpras', viewPath: __DIR__.'/../Resources/views/pages');

        $this->daftarkanRoute();
    }

    /**
     * Route modul Sarpras. Dilewati bila route sudah di-cache.
     */
    private function daftarkanRoute(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware(['web', 'auth', 'can:'.IzinSarpras::AksesSarpras->value])
            ->domain('sarpras.'.config('sisfo.domain'))
            ->name('sarpras.')
            ->group(function (): void {
                Route::livewire('/', 'sarpras::barang')->name('beranda');
                Route::livewire('/barang/tambah', 'sarpras::barang-form')->name('barang.tambah');
                Route::livewire('/barang/{barang}', 'sarpras::barang-detail')->name('barang.detail');
                Route::livewire('/barang/{barang}/ubah', 'sarpras::barang-form')->name('barang.ubah');
                Route::livewire('/impor', 'sarpras::impor')->name('impor');
                Route::livewire('/kategori-lokasi', 'sarpras::referensi')->name('referensi');
                Route::livewire('/pengaturan', 'sarpras::pengaturan')->name('pengaturan');
            });
    }
}
