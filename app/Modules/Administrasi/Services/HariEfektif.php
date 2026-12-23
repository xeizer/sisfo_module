<?php

namespace App\Modules\Administrasi\Services;

use App\Modules\Administrasi\Enums\JenisAgenda;
use App\Modules\Administrasi\Models\Kalender;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

/**
 * Hari efektif sekolah: Senin–Jumat dikurangi tanggal yang tercakup agenda Libur di Kalender Akademik.
 */
class HariEfektif
{
    /**
     * Tanggal hari efektif dalam satu bulan, urut naik.
     *
     * @return list<CarbonImmutable>
     */
    public function dalamBulan(CarbonImmutable $bulan): array
    {
        $libur = $this->tanggalLibur($bulan);
        $hasil = [];

        foreach (CarbonPeriod::create($bulan->startOfMonth(), $bulan->endOfMonth()->startOfDay()) as $tanggal) {
            if ($tanggal->isWeekday() && ! isset($libur[$tanggal->toDateString()])) {
                $hasil[] = CarbonImmutable::instance($tanggal);
            }
        }

        return $hasil;
    }

    /**
     * Tanggal libur (Senin–Jumat saja) dalam bulan: Y-m-d => judul agenda.
     *
     * @return array<string, string>
     */
    public function tanggalLibur(CarbonImmutable $bulan): array
    {
        // Semua tanggal dinormalkan ke zona yang sama (hanya bagian Y-m-d) agar perbandingan tidak meleset WIB/UTC.
        $awal = CarbonImmutable::parse($bulan->startOfMonth()->toDateString());
        $akhir = CarbonImmutable::parse($bulan->endOfMonth()->toDateString());
        $libur = [];

        $agenda = Kalender::query()->where('jenis', JenisAgenda::Libur)->dalamRentang($awal, $akhir)->orderBy('mulai')->get();
        foreach ($agenda as $satu) {
            $mulai = CarbonImmutable::parse($satu->mulai->toDateString())->max($awal);
            $selesai = CarbonImmutable::parse($satu->selesai->toDateString())->min($akhir);

            foreach (CarbonPeriod::create($mulai, $selesai) as $tanggal) {
                if ($tanggal->isWeekday()) {
                    $libur[$tanggal->toDateString()] ??= $satu->judul;
                }
            }
        }

        ksort($libur);

        return $libur;
    }
}
