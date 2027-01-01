{{--
    Dialog konfirmasi bersama, pengganti wire:confirm. Dipasang sekali di <x-sisfo.dokumen> (halaman ber-Livewire).
    Memakai elemen <dialog> bawaan: latar tidak bisa diklik, Esc menutup, fokus kembali ke tombol asal.
    Fokus awal di tombol Batal, sehingga Enter yang tidak disengaja tidak menjalankan aksi.

    Pemakaian (dari tombol di dalam komponen Livewire):
      <button type="button" wire:loading.attr="disabled" wire:target="hapus"
          x-on:click="$dispatch('konfirmasi', {
              judul: 'Hapus kategori?',
              pesan: @js('Kategori "'.$nama.'" akan dihapus.'),
              tombol: 'Ya, hapus',
              bahaya: true,                              // tombol merah + ikon peringatan
              rincian: [['Barang', '100'], ['Unit', '1.597']],  // opsional
              aksi: () => $wire.hapus({{ $id }}),
          })">Hapus</button>

    Teks dipasang via x-text (bukan HTML). Tanpa fungsi aksi, dialog tidak dibuka.
    Dialog ini hanya kenyamanan; izin dan validasi tetap wajib diperiksa di server.
--}}
<div
    x-data="{
        judul: '',
        pesan: '',
        tombol: '',
        bahaya: false,
        rincian: [],
        aksi: null,
        buka(detail) {
            const data = Array.isArray(detail) ? (detail[0] ?? {}) : (detail ?? {});
            if (typeof data.aksi !== 'function') { return; }
            this.judul = String(data.judul ?? 'Lanjutkan?');
            this.pesan = String(data.pesan ?? '');
            this.tombol = String(data.tombol ?? 'Ya, lanjutkan');
            this.bahaya = data.bahaya === true;
            this.rincian = Array.isArray(data.rincian) ? data.rincian.map((r) => [String(r?.[0] ?? ''), String(r?.[1] ?? '')]) : [];
            this.aksi = data.aksi;
            if (! this.$refs.dialog.open) { this.$refs.dialog.showModal(); }
            this.$nextTick(() => this.$refs.batal.focus());
        },
        setuju() {
            const aksi = this.aksi;
            this.aksi = null;
            this.$refs.dialog.close();
            if (aksi) { aksi(); }
        },
    }"
    x-on:konfirmasi.window="buka($event.detail)"
    class="print:hidden"
    data-konfirmasi
>
    <dialog x-ref="dialog" x-on:close="aksi = null" x-on:click.self="$refs.dialog.close()"
        aria-labelledby="konfirmasi-judul" aria-describedby="konfirmasi-pesan"
        class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border-0 bg-white p-0 text-slate-800 shadow-2xl ring-1 ring-slate-200 backdrop:bg-slate-900/50 backdrop:backdrop-blur-[2px]">
        <div class="p-6">
            <div class="flex gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-full" :class="bahaya ? 'bg-rose-100 text-rose-600' : 'bg-utama-100 text-utama-600'" aria-hidden="true">
                    <svg x-show="bahaya" class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/></svg>
                    <svg x-show="! bahaya" class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <p id="konfirmasi-judul" class="text-lg font-bold text-slate-900" x-text="judul"></p>
                    <p id="konfirmasi-pesan" class="mt-1 text-sm leading-relaxed break-words text-slate-600" x-show="pesan !== ''" x-text="pesan"></p>
                    <template x-if="rincian.length > 0">
                        <dl class="mt-4 flex flex-wrap justify-around gap-x-6 gap-y-2 rounded-xl bg-slate-50 p-3 text-center ring-1 ring-slate-200">
                            <template x-for="(baris, i) in rincian" :key="i">
                                <div class="flex flex-col-reverse">
                                    <dt class="text-xs text-slate-500" x-text="baris[0]"></dt>
                                    <dd class="text-base font-extrabold whitespace-nowrap text-slate-900" x-text="baris[1]"></dd>
                                </div>
                            </template>
                        </dl>
                    </template>
                </div>
            </div>
            <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button type="button" x-ref="batal" x-on:click="$refs.dialog.close()" autofocus
                    class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-utama-500 focus-visible:ring-offset-2 focus-visible:outline-none">Batal</button>
                <button type="button" x-on:click="setuju()" x-text="tombol"
                    class="rounded-lg px-4 py-2 text-sm font-semibold text-white shadow-sm focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none"
                    :class="bahaya ? 'bg-rose-600 hover:bg-rose-700 focus-visible:ring-rose-500' : 'bg-utama-600 hover:bg-utama-700 focus-visible:ring-utama-500'"></button>
            </div>
        </div>
    </dialog>
</div>
