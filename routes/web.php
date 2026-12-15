<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/**
 * Halaman uji coba sinkron Dapodik (sementara, hanya di environment local).
 * Hapus blok ini bersama folder resources/views/pages/ujicoba-sinkron setelah sync final siap.
 */
if (app()->environment('local')) {
    Route::livewire('/ujicoba-sinkron', 'pages::ujicoba-sinkron.index')->name('ujicoba-sinkron');
}
