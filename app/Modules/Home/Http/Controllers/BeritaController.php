<?php

namespace App\Modules\Home\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Models\Berita;
use App\Modules\Home\Services\DataBeranda;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Halaman publik berita sekolah. Hanya berita yang sudah terbit; draf dan terjadwal = 404.
 */
class BeritaController extends Controller
{
    public function index(Request $request, DataBeranda $data): View
    {
        $cari = trim((string) $request->string('cari'));

        $berita = Berita::query()
            ->terbit()
            ->when($cari !== '', fn (Builder $query) => $query->whereLike('judul', '%'.mb_substr($cari, 0, 100).'%', caseSensitive: false))
            ->latest('terbit_pada')
            ->latest('id')
            ->paginate(9)
            ->withQueryString();

        return view('home::berita.index', [
            ...$data->tataLetak(),
            'berita' => $berita,
            'cari' => $cari,
            'pita' => $data->pitaPenting(),
        ]);
    }

    public function show(string $slug, DataBeranda $data): View
    {
        $berita = Berita::query()->terbit()->where('slug', $slug)->firstOrFail();

        return view('home::berita.show', [
            ...$data->tataLetak(),
            'berita' => $berita,
            'lainnya' => $data->beritaTerbaru(3, $berita->id),
        ]);
    }
}
