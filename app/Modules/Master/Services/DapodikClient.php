<?php

namespace App\Modules\Master\Services;

use App\Modules\Master\Exceptions\DapodikException;
use App\Modules\Master\Models\KoneksiDapodik;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Pengambil data dari Web Service Dapodik.
 */
class DapodikClient
{
    public function __construct(private KoneksiDapodik $koneksi) {}

    /**
     * Ambil isi `rows` dari satu endpoint Web Service Dapodik.
     *
     * @param  array<string, string>  $parameter
     * @return array<array-key, mixed>
     *
     * @throws DapodikException
     */
    public function ambil(string $endpoint, array $parameter = []): array
    {
        $url = "http://{$this->koneksi->alamat_ip}:{$this->koneksi->port}/WebService/{$endpoint}";

        try {
            $response = Http::withToken($this->koneksi->token)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(60)
                ->get($url, ['npsn' => $this->koneksi->npsn, ...$parameter]);
        } catch (ConnectionException) {
            throw new DapodikException(
                "Dapodik di {$this->koneksi->alamat_ip}:{$this->koneksi->port} tidak bisa dihubungi saat mengambil {$endpoint}. "
                .'Pastikan laptop operator menyala, Dapodik berjalan, dan satu jaringan.'
            );
        }

        if ($response->failed()) {
            throw new DapodikException("Dapodik menolak permintaan {$endpoint} (HTTP {$response->status()}). Periksa token, NPSN, dan pengaturan Web Service.");
        }

        $data = json_decode($response->body(), true);

        if (! is_array($data) || ! array_key_exists('rows', $data) || ! is_array($data['rows'])) {
            throw new DapodikException("Respons {$endpoint} dari Dapodik tidak dikenali. Periksa token dan pengaturan Web Service di Dapodik.");
        }

        return $data['rows'];
    }
}
