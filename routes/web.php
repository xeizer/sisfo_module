<?php

use Illuminate\Support\Facades\Route;

/**
 * Home di domain utama. Sementara berupa halaman "Sedang Dalam Pengembangan"
 * berisi daftar modul.
 *
 * Domain dipasang lewat group (bukan ->domain() setelah Route::view) supaya
 * route didaftarkan dengan domainnya; jika tidak, route ber-URI sama saling menimpa.
 */
Route::domain(config('sisfo.domain'))->group(function (): void {
    Route::view('/', 'segera', ['subdomain' => null])->name('home');
});

/**
 * Subdomain modul yang belum dibuat: semua jalur menampilkan halaman sementara.
 * Route::view dipakai (bukan closure) supaya tetap bisa route:cache.
 */
foreach (array_keys(config('sisfo.modul_segera', [])) as $subdomain) {
    Route::domain($subdomain.'.'.config('sisfo.domain'))->group(function () use ($subdomain): void {
        Route::view('/{jalur?}', 'segera', ['subdomain' => $subdomain])
            ->where('jalur', '.*')
            ->name("segera.{$subdomain}");
    });
}
