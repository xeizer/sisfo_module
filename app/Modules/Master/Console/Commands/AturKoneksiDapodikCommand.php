<?php

namespace App\Modules\Master\Console\Commands;

use App\Modules\Master\Models\KoneksiDapodik;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('master:koneksi-dapodik')]
#[Description('Atur alamat, port, NPSN, dan token Web Service Dapodik')]
class AturKoneksiDapodikCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $koneksi = KoneksiDapodik::query()->firstOrNew();

        $input = [
            'alamat_ip' => $this->ask('Alamat IP laptop Dapodik', $koneksi->alamat_ip),
            'port' => $this->ask('Port Web Service', (string) ($koneksi->port ?? 5774)),
            'npsn' => $this->ask('NPSN sekolah', $koneksi->npsn),
            'token' => $this->secret($koneksi->exists ? 'Token Web Service (kosongkan bila tidak diganti)' : 'Token Web Service'),
        ];

        if ($koneksi->exists && blank($input['token'])) {
            $input['token'] = $koneksi->token;
        }

        $validator = Validator::make($input, [
            'alamat_ip' => ['required', 'ip'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'npsn' => ['required', 'digits:8'],
            'token' => ['required', 'string', 'max:255'],
        ], attributes: [
            'alamat_ip' => 'alamat IP',
            'npsn' => 'NPSN',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $pesan) {
                $this->error($pesan);
            }

            return self::FAILURE;
        }

        $koneksi->fill($validator->validated())->save();

        $this->info("Koneksi Dapodik tersimpan: {$koneksi->alamat_ip}:{$koneksi->port}, NPSN {$koneksi->npsn}. Token tersimpan dan tidak ditampilkan.");

        return self::SUCCESS;
    }
}
