<?php

namespace App\Modules\Home\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Pengaturan;
use App\Modules\Home\Services\DataBeranda;
use Illuminate\Contracts\View\View;

/**
 * Halaman publik sekolah (landing page). Bagian yang belum diisi tidak ditampilkan.
 */
class BerandaController extends Controller
{
    public function __invoke(DataBeranda $data): View
    {
        return view('home::beranda', [
            'sekolah' => $data->sekolah(),
            'statistik' => $data->statistik(),
            'sarana' => $data->sarana(),
            'kepalaSekolah' => $data->kepalaSekolah(),
            'programKeahlian' => $data->programKeahlian(),
            'alamat' => $data->alamat(),
            'tautanPeta' => $data->tautanPeta(),
            'mediaSosial' => $data->mediaSosial(),
            'layanan' => $data->layanan(),
            'tagline' => Pengaturan::ambil(Pengaturan::TAGLINE),
            'sambutan' => $data->baris(Pengaturan::ambil(Pengaturan::SAMBUTAN)),
            'visi' => Pengaturan::ambil(Pengaturan::VISI),
            'misi' => $data->baris(Pengaturan::ambil(Pengaturan::MISI)),
            'tujuan' => $data->baris(Pengaturan::ambil(Pengaturan::TUJUAN)),
            'fotoHero' => Pengaturan::urlBerkas(Pengaturan::FOTO_HERO),
            'fotoKepsek' => Pengaturan::urlBerkas(Pengaturan::FOTO_KEPSEK),
            'galeri' => $data->galeri(),
            'telepon' => $data->telepon(),
            'email' => $data->email(),
            'whatsapp' => Pengaturan::ambil(Pengaturan::WHATSAPP),
            'labelWhatsapp' => Pengaturan::ambil(Pengaturan::LABEL_WHATSAPP) ?? 'WhatsApp',
            'tautanWhatsapp' => $data->tautanWhatsapp(),
            'beritaTerbaru' => $data->beritaTerbaru(3),
            'pengumumanTerbaru' => $data->pengumumanTerbaru(5),
            'pita' => $data->pitaPenting(),
        ]);
    }
}
