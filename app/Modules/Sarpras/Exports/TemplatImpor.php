<?php

namespace App\Modules\Sarpras\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Templat impor barang: kolom sama dengan Rekap Belanja Modal (BOS) ditambah Lokasi, Kategori, dan Pencatatan.
 * Kolom tanggal dan kode berformat teks agar tidak diubah Excel; tanggal ditulis YYYY/MM/DD.
 */
class TemplatImpor implements FromArray, ShouldAutoSize, WithColumnFormatting, WithHeadings, WithStyles, WithTitle
{
    public function __construct(private ?string $npsn, private ?string $kodeLokasi) {}

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'No.', 'NPSN', 'Kode Lokasi', 'Nomor BAST', 'Tanggal BAST', 'Nama Penyedia', 'Sumber', 'Kode Barang',
            'Nama Barang', 'Nama Spesifik', 'Spesifikasi', 'Merk', 'Warna', 'Bahan', 'Harga Satuan', 'Jumlah', 'Satuan',
            'Total Harga', 'Keterangan', 'Lokasi', 'Kategori', 'Jenis', 'Pencatatan',
        ];
    }

    /**
     * @return list<list<string|int|null>>
     */
    public function array(): array
    {
        return [[
            1, $this->npsn, $this->kodeLokasi, 'CONTOH/INV/001', '2026/02/26', 'Nama Toko', 'BOS Reguler', '1.3.2.06.01.01.048',
            'Uninterruptible Power Supply (UPS)', 'UPS', '1300 VA 220 VAC', 'ICA', 'Hitam', 'Besi', 3500000, 15, 'Unit',
            52500000, 'Hapus baris contoh ini sebelum impor', 'Lab TKJ', 'Elektronik, Komputer & TIK', 'Modal', 'Per unit',
        ]];
    }

    /**
     * @return array<string, string>
     */
    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'C' => NumberFormat::FORMAT_TEXT,
            'D' => NumberFormat::FORMAT_TEXT,
            'E' => NumberFormat::FORMAT_TEXT,
            'H' => NumberFormat::FORMAT_TEXT,
            'O' => '#,##0',
            'R' => '#,##0',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    public function title(): string
    {
        return 'PDM';
    }
}
