{{--
    Hasil pembuatan akun: password ditampilkan sekali, bisa dicetak sebagai kartu.
    $hasil: list<array{nama, username, password, peringatan, peran}>
    Komponen pemakai wajib punya aksi tutupHasil().
--}}
<div class="rounded-2xl bg-amber-50 p-5 ring-1 ring-amber-200 print:hidden" role="alert">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="font-semibold text-amber-900">{{ count($hasil) }} akun berhasil dibuat</p>
            <p class="mt-1 text-sm text-amber-800">Cetak atau catat sekarang. Password hanya ditampilkan sekali dan pengguna wajib menggantinya saat login pertama.</p>
        </div>
        <div class="flex gap-2">
            <button type="button" onclick="window.print()" class="rounded-lg bg-amber-600 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-700">Cetak kartu akun</button>
            <button type="button" wire:loading.attr="disabled" wire:target="tutupHasil"
                x-on:click="$dispatch('konfirmasi', {
                    judul: 'Sudah dicetak atau dicatat?',
                    pesan: 'Setelah ditutup, password awal tidak bisa ditampilkan lagi. Akun yang belum tercatat harus direset ulang.',
                    tombol: 'Ya, sudah dicatat',
                    bahaya: true,
                    aksi: () => $wire.tutupHasil(),
                })"
                class="rounded-lg px-3 py-2 text-sm font-semibold text-amber-800 hover:bg-amber-100">Selesai, tutup</button>
        </div>
    </div>

    <div class="mt-4 overflow-x-auto rounded-xl bg-white ring-1 ring-amber-200">
        <table class="min-w-full divide-y divide-amber-100 text-sm">
            <thead class="text-left text-xs font-semibold uppercase tracking-wider text-amber-800">
                <tr>
                    <th scope="col" class="px-4 py-2">Nama</th>
                    <th scope="col" class="px-4 py-2">Username</th>
                    <th scope="col" class="px-4 py-2">Password</th>
                    <th scope="col" class="px-4 py-2">Role</th>
                    <th scope="col" class="px-4 py-2">Catatan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-amber-50">
                @foreach ($hasil as $akun)
                    <tr wire:key="hasil-{{ $akun['username'] }}">
                        <td class="px-4 py-2 text-slate-900">{{ $akun['nama'] }}</td>
                        <td class="px-4 py-2 font-mono text-slate-700">{{ $akun['username'] }}</td>
                        <td class="select-all px-4 py-2 font-mono font-bold tracking-wider text-slate-900">{{ $akun['password'] }}</td>
                        <td class="px-4 py-2 text-xs text-slate-600">{{ implode(', ', $akun['peran'] ?? []) ?: '—' }}</td>
                        <td class="px-4 py-2 text-xs text-amber-800">{{ $akun['peringatan'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

{{-- Hanya tampil saat dicetak --}}
<div class="hidden grid-cols-2 gap-4 print:grid">
    @foreach ($hasil as $akun)
        <div class="break-inside-avoid rounded-lg border border-slate-400 p-4 text-sm text-black">
            <div class="flex items-center gap-2 border-b border-slate-300 pb-2">
                <img src="{{ \App\Models\Pengaturan::urlLogo() }}" alt="" class="size-8 object-contain">
                <div class="leading-tight">
                    <p class="font-bold">Akun {{ \App\Models\Pengaturan::namaLengkap() }}</p>
                    <p class="text-xs">{{ route('saya.login') }}</p>
                </div>
            </div>
            <p class="mt-2 font-semibold">{{ $akun['nama'] }}</p>
            <p class="mt-1">Username: <span class="font-mono font-bold">{{ $akun['username'] }}</span></p>
            <p>Password: <span class="font-mono font-bold">{{ $akun['password'] }}</span></p>
            <p class="mt-2 text-xs">Wajib ganti password saat login pertama. Jangan berikan kartu ini kepada orang lain.</p>
        </div>
    @endforeach
</div>
