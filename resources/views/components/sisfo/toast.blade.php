{{--
    Toast bersama untuk konfirmasi singkat atas aksi kecil. Dipasang sekali di <x-sisfo.dokumen> (halaman ber-Livewire).
    Pesan penting, panjang, atau gagal tetap memakai notifikasi di dalam halaman (lihat .ai/rules/modules.md).

    Pemakaian:
      PHP (komponen Livewire): $this->dispatch('toast', pesan: 'Urutan galeri diubah.');
                               $this->dispatch('toast', pesan: 'Sebagian data dilewati.', jenis: 'peringatan');
      Alpine/JS:               $dispatch('toast', { pesan: 'Disalin.' })

    Teks dipasang via x-text (bukan HTML). Hilang otomatis (4 detik, peringatan 7 detik), berhenti saat disorot.
--}}
<div
    x-data="{
        daftar: [],
        urut: 0,
        tambah(detail) {
            const data = Array.isArray(detail) ? (detail[0] ?? {}) : (detail ?? {});
            const pesan = String(data.pesan ?? '').trim();
            if (pesan === '') { return; }
            const jenis = data.jenis === 'peringatan' ? 'peringatan' : 'berhasil';
            const toast = { id: ++this.urut, pesan, jenis, durasi: jenis === 'peringatan' ? 7000 : 4000, pengatur: null };
            this.daftar.push(toast);
            while (this.daftar.length > 3) { this.tutup(this.daftar[0].id); }
            this.jalankan(toast);
        },
        jalankan(toast) {
            clearTimeout(toast.pengatur);
            toast.pengatur = setTimeout(() => this.tutup(toast.id), toast.durasi);
        },
        jeda(toast) { clearTimeout(toast.pengatur); },
        tutup(id) {
            const toast = this.daftar.find((t) => t.id === id);
            if (toast) { clearTimeout(toast.pengatur); }
            this.daftar = this.daftar.filter((t) => t.id !== id);
        },
    }"
    x-on:toast.window="tambah($event.detail)"
    class="pointer-events-none fixed inset-x-0 bottom-0 z-[60] flex flex-col items-center gap-2 p-4 sm:items-end sm:p-6"
    role="status"
    aria-live="polite"
    data-toast
>
    <template x-for="toast in daftar" :key="toast.id">
        <div
            x-transition:enter="transition duration-200 ease-out"
            x-transition:enter-start="translate-y-2 opacity-0"
            x-transition:enter-end="translate-y-0 opacity-100"
            x-transition:leave="transition duration-150 ease-in"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            x-on:mouseenter="jeda(toast)"
            x-on:mouseleave="jalankan(toast)"
            class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl px-4 py-3 text-sm shadow-lg ring-1"
            :class="toast.jenis === 'peringatan' ? 'bg-amber-50 text-amber-900 ring-amber-200' : 'bg-slate-900 text-white ring-slate-800'"
        >
            <span class="mt-0.5 size-2 shrink-0 rounded-full" :class="toast.jenis === 'peringatan' ? 'bg-amber-500' : 'bg-emerald-400'" aria-hidden="true"></span>
            <p class="flex-1" x-text="toast.pesan"></p>
            <button type="button" x-on:click="tutup(toast.id)" class="-m-1 rounded p-1 opacity-70 hover:opacity-100" aria-label="Tutup pemberitahuan">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </template>
</div>
