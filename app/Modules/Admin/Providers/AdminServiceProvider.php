<?php

namespace App\Modules\Admin\Providers;

use App\Modules\Admin\Enums\IzinAdmin;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Modul Admin: pengelolaan lintas modul di subdomain admin.{domain}.
 */
class AdminServiceProvider extends ServiceProvider
{
    /**
     * Daftarkan migration, view (layout), halaman Livewire, dan route modul Admin.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'admin');
        Livewire::addNamespace('admin', viewPath: __DIR__.'/../Resources/views/pages');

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

        Route::middleware(['web', 'auth', 'can:'.IzinAdmin::AksesAdmin->value])
            ->domain('admin.'.config('sisfo.domain'))
            ->name('admin.')
            ->group(function (): void {
                Route::livewire('/', 'admin::beranda')->name('beranda');
                Route::livewire('/pengguna', 'admin::pengguna')->name('pengguna');
                Route::livewire('/akun-gtk', 'admin::akun-gtk')->name('akun-gtk');
                Route::livewire('/akun-siswa', 'admin::akun-siswa')->name('akun-siswa');
                Route::livewire('/pengaturan', 'admin::pengaturan')->name('pengaturan');
                Route::livewire('/sinkron', 'admin::sinkron')->name('sinkron');
                Route::livewire('/hak-akses', 'admin::hak-akses')->name('hak-akses');
                Route::livewire('/profil-sekolah', 'admin::profil-sekolah')->name('profil-sekolah');

                Route::livewire('/berita', 'admin::informasi.berita')->name('berita');
                Route::livewire('/berita/tulis', 'admin::informasi.berita-form')->name('berita.tulis');
                Route::livewire('/berita/{berita}/ubah', 'admin::informasi.berita-form')->name('berita.ubah');
                Route::livewire('/pengumuman', 'admin::informasi.pengumuman')->name('pengumuman');
                Route::livewire('/pengumuman/tulis', 'admin::informasi.pengumuman-form')->name('pengumuman.tulis');
                Route::livewire('/pengumuman/{pengumuman}/ubah', 'admin::informasi.pengumuman-form')->name('pengumuman.ubah');

                Route::middleware('can:'.IzinAdmin::LihatMaster->value)
                    ->prefix('master')
                    ->name('master.')
                    ->group(function (): void {
                        Route::livewire('/siswa', 'admin::master.siswa')->name('siswa');
                        Route::livewire('/gtk', 'admin::master.gtk')->name('gtk');
                        Route::livewire('/rombel', 'admin::master.rombel')->name('rombel');
                        Route::livewire('/jurusan', 'admin::master.jurusan')->name('jurusan');
                    });
            });
    }
}
