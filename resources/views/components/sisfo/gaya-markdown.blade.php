{{--
    Gaya teks hasil Markdown (berita, pengumuman). Bungkus HTML-nya dengan class "kabar-isi".
    Dipakai halaman publik Home dan pratinjau di Admin supaya tampilannya sama.
--}}
<style>
    .kabar-isi > * + * { margin-top: 1rem; }
    .kabar-isi h1, .kabar-isi h2 { font-size: 1.25rem; font-weight: 800; color: rgb(15 23 42); margin-top: 1.75rem; }
    .kabar-isi h3 { font-size: 1.1rem; font-weight: 700; color: rgb(15 23 42); margin-top: 1.5rem; }
    .kabar-isi ul { list-style: disc; padding-left: 1.5rem; }
    .kabar-isi ol { list-style: decimal; padding-left: 1.5rem; }
    .kabar-isi blockquote { border-left: 4px solid rgb(199 210 254); padding-left: 1rem; font-style: italic; color: rgb(71 85 105); }
    .kabar-isi a { font-weight: 600; color: var(--color-utama-700); text-decoration: underline; }
    .kabar-isi strong { color: rgb(15 23 42); }
    .kabar-isi code { background: rgb(241 245 249); border-radius: .25rem; padding: 0 .25rem; font-size: .9em; }
    .kabar-isi img { max-width: 100%; border-radius: .75rem; }
    .kabar-isi hr { border-color: rgb(226 232 240); }
</style>
