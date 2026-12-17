{{--
    Tabel ringkasan hasil sinkron Dapodik.
    $ringkasan: array<string, array{total, baru, dinonaktifkan, aktif_kembali, dihapus, dilewati}>
--}}
<div class="overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead class="text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
            <tr>
                <th scope="col" class="py-2 pr-4">Data</th>
                @foreach (['Total', 'Baru', 'Dinonaktifkan', 'Aktif kembali', 'Dihapus', 'Dilewati'] as $judul)
                    <th scope="col" class="px-3 py-2 text-right">{{ $judul }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($ringkasan as $jenis => $angka)
                <tr>
                    <td class="py-2 pr-4 font-medium capitalize text-slate-800">{{ str_replace('_', ' ', $jenis) }}</td>
                    @foreach (['total', 'baru', 'dinonaktifkan', 'aktif_kembali', 'dihapus', 'dilewati'] as $kolom)
                        <td class="px-3 py-2 text-right tabular-nums text-slate-700">{{ number_format($angka[$kolom] ?? 0, 0, ',', '.') }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
