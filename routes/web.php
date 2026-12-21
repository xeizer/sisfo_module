<?php

use Illuminate\Support\Facades\Route;

/**
 * Home (domain utama) didaftarkan oleh modul Home.
 *
 * Subdomain modul yang belum dibuat: semua jalur menampilkan halaman sementara.
 * Route::view dipakai (bukan closure) supaya tetap bisa route:cache.
 * Domain dipasang lewat group (bukan ->domain() setelah Route::view) supaya
 * route didaftarkan dengan domainnya; jika tidak, route ber-URI sama saling menimpa.
 */
foreach (array_keys(config('sisfo.modul_segera', [])) as $subdomain) {
    Route::domain($subdomain.'.'.config('sisfo.domain'))->group(function () use ($subdomain): void {
        Route::view('/{jalur?}', 'segera', ['subdomain' => $subdomain])
            ->where('jalur', '.*')
            ->name("segera.{$subdomain}");
    });
}
