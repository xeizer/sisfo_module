<?php

namespace App\Modules\Home\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\Pengumuman;
use App\Modules\Home\Services\DataBeranda;
use Illuminate\Contracts\View\View;

/**
 * Halaman publik pengumuman. Daftar hanya yang berlaku (penting di atas);
 * detail juga bisa dibuka setelah berakhir agar tautan yang sudah dibagikan tidak mati.
 */
class PengumumanController extends Controller
{
    public function index(DataBeranda $data): View
    {
        $pengumuman = Pengumuman::query()
            ->berlaku()
            ->orderByDesc('penting')
            ->latest('terbit_pada')
            ->latest('id')
            ->paginate(15);

        return view('home::pengumuman.index', [
            ...$data->tataLetak(),
            'pengumuman' => $pengumuman,
            'pita' => $data->pitaPenting(),
        ]);
    }

    public function show(string $slug, DataBeranda $data): View
    {
        $pengumuman = Pengumuman::query()->terbit()->where('slug', $slug)->firstOrFail();

        return view('home::pengumuman.show', [
            ...$data->tataLetak(),
            'pengumuman' => $pengumuman,
        ]);
    }
}
