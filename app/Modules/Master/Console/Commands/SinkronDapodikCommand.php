<?php

namespace App\Modules\Master\Console\Commands;

use App\Modules\Master\Exceptions\DapodikException;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Services\SinkronDapodik;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('master:sinkron-dapodik
    {--semester= : Kode semester Dapodik, misalnya 20261 (bawaan: semester aktif)}
    {--paksa : Tetap jalan walau jumlah GTK/siswa aktif turun drastis}')]
#[Description('Sinkron data master (sekolah, GTK, rombel, siswa) dari Web Service Dapodik')]
class SinkronDapodikCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(SinkronDapodik $sinkron): int
    {
        $semesterId = $this->option('semester')
            ?? Semester::query()->where('aktif', true)->value('semester_id');

        if ($semesterId === null) {
            $this->error('Belum ada semester aktif. Isi kode semester, misalnya: --semester=20261');

            return self::FAILURE;
        }

        $this->info("Mengambil data semester {$semesterId} dari Dapodik...");

        try {
            $ringkasan = $sinkron->jalankan((string) $semesterId, paksa: (bool) $this->option('paksa'));
        } catch (DapodikException $exception) {
            $exception->dibatalkan
                ? $this->warn('Sync dibatalkan: '.$exception->getMessage())
                : $this->error('Sync gagal: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Data', 'Total', 'Baru', 'Dinonaktifkan', 'Aktif kembali', 'Dihapus', 'Dilewati'],
            collect($ringkasan)->map(fn (array $angka, string $jenis): array => [
                str_replace('_', ' ', $jenis),
                $angka['total'],
                $angka['baru'],
                $angka['dinonaktifkan'],
                $angka['aktif_kembali'],
                $angka['dihapus'],
                $angka['dilewati'],
            ])->values()->all(),
        );

        $this->info('Sync selesai.');

        return self::SUCCESS;
    }
}
