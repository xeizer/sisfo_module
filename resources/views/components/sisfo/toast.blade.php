{{--
    Toast bersama untuk semua notifikasi. Dipasang sekali di <x-sisfo.dokumen> (halaman ber-Livewire).
    Jenis: berhasil (hilang sendiri 4–10 detik menurut panjang teks, berhenti saat disorot),
           peringatan dan gagal (tetap tampil sampai ditutup).

    Pemakaian:
      Livewire: $this->dispatch('toast', pesan: 'Data disimpan.');
                $this->dispatch('toast', pesan: 'Koneksi gagal.', jenis: 'gagal');
      Alpine:   $dispatch('toast', { pesan: 'Disalin.' })
      Redirect: ->with('status' | 'peringatan' | 'gagal', 'Pesan') atau session()->flash(...)

    Teks dipasang via x-text (bukan HTML).
--}}
@php
    $toastAwal = collect(['status' => 'berhasil', 'peringatan' => 'peringatan', 'gagal' => 'gagal'])
        ->filter(fn (string $jenis, string $kunci): bool => filled(session($kunci)))
        ->map(fn (string $jenis, string $kunci): array => ['pesan' => (string) session($kunci), 'jenis' => $jenis])
        ->values()
        ->all();
@endphp
<div
    x-data="{
        daftar: [],
        urut: 0,
        tambah(detail) {
            const data = Array.isArray(detail) ? (detail[0] ?? {}) : (detail ?? {});
            const pesan = String(data.pesan ?? '').trim();
            if (pesan === '') { return; }
            const jenis = ['peringatan', 'gagal'].includes(data.jenis) ? data.jenis : 'berhasil';
            const durasi = jenis === 'berhasil' ? Math.min(10000, Math.max(4000, pesan.length * 60)) : null;
            const toast = { id: ++this.urut, pesan, jenis, durasi, pengatur: null };
            this.daftar.push(toast);
            while (this.daftar.length > 4) { this.tutup(this.daftar[0].id); }
            this.jalankan(toast);
        },
        jalankan(toast) {
            clearTimeout(toast.pengatur);
            if (toast.durasi) { toast.pengatur = setTimeout(() => this.tutup(toast.id), toast.durasi); }
        },
        jeda(toast) { clearTimeout(toast.pengatur); },
        tutup(id) {
            const toast = this.daftar.find((t) => t.id === id);
            if (toast) { clearTimeout(toast.pengatur); }
            this.daftar = this.daftar.filter((t) => t.id !== id);
        },
    }"
    x-init="@js($toastAwal).forEach((t) => tambah(t))"
    x-on:toast.window="tambah($event.detail)"
    class="pointer-events-none fixed inset-x-0 bottom-0 z-[60] flex flex-col items-center gap-2 p-4 sm:items-end sm:p-6 print:hidden"
    aria-live="polite"
    data-toast
>
    @foreach ($toastAwal as $toast)
        {{-- Cadangan tanpa JavaScript: pesan flash tetap terbaca. --}}
        <noscript><p class="pointer-events-auto w-full max-w-sm rounded-xl bg-slate-900 px-4 py-3 text-sm text-white">{{ $toast['pesan'] }}</p></noscript>
    @endforeach
    <template x-for="toast in daftar" :key="toast.id">
        <div
            x-on:mouseenter="jeda(toast)"
            x-on:mouseleave="jalankan(toast)"
            class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl px-4 py-3 text-sm shadow-lg ring-1"
            :class="{
                'bg-slate-900 text-white ring-slate-800': toast.jenis === 'berhasil',
                'bg-amber-50 text-amber-900 ring-amber-200': toast.jenis === 'peringatan',
                'bg-rose-50 text-rose-900 ring-rose-200': toast.jenis === 'gagal',
            }"
            :role="toast.jenis === 'gagal' ? 'alert' : 'status'"
        >
            <span class="mt-1.5 size-2 shrink-0 rounded-full" aria-hidden="true"
                :class="{ 'bg-emerald-400': toast.jenis === 'berhasil', 'bg-amber-500': toast.jenis === 'peringatan', 'bg-rose-500': toast.jenis === 'gagal' }"></span>
            <p class="flex-1 leading-relaxed" x-text="toast.pesan"></p>
            <button type="button" x-on:click="tutup(toast.id)" class="-m-1 rounded p-1 opacity-70 hover:opacity-100" aria-label="Tutup pemberitahuan">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </template>
</div>
