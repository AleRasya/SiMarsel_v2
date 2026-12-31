# Panduan Pop Up

Semua pop up di SiMarsel memakai satu komponen Blade: `<x-popup>`. Jangan menulis pop up dari nol (`fixed inset-0 ...`). Dengan komponen ini tampilan, fokus keyboard, tombol Esc, klik di luar, dan mode gelap otomatis sama di semua halaman.

File: `resources/views/components/popup/` (`index.blade.php`, `footer.blade.php`, `button.blade.php`).

## Pilih jenis pop up

| Kebutuhan | Pakai | Contoh |
|---|---|---|
| Hapus / tindakan yang tidak bisa dibatalkan | `variant="danger" alert` | Hapus divisi, Hapus akun |
| Peringatan / konfirmasi sebelum lanjut | `variant="warning" alert` | Buang perubahan, Konfirmasi perubahan Funnel/Source |
| Informasi / hasil sukses | `variant="info"` atau `"success"` | Status diubah ke Posted |
| Form (tambah / edit) | tanpa `variant` | Tambah Akun, Edit Kode Promo |
| Isi lebar (tabel) | tanpa `variant`, `size="3xl"` atau `"6xl"` | Input Massal, Detail Penggunaan |

Dengan `variant` ikon di tengah dan judul rata tengah. Tanpa `variant` judul rata kiri, cocok untuk form.

## Template: konfirmasi hapus

```blade
<x-popup id="delete-item" show="modal === 'delete'" busy="saving" variant="danger" alert size="sm">
    <x-slot:title>Hapus <span x-text="deleting?.name"></span>?</x-slot:title>
    <x-slot:description>Tindakan ini tidak bisa dibatalkan.</x-slot:description>

    <p role="alert" x-show="formError" x-text="formError" class="mt-4 text-xs text-[#B91C1C]"></p>

    <x-popup.footer>
        <x-popup.button data-dialog-initial x-bind:disabled="saving" @click="closeModal()">Batal</x-popup.button>
        <x-popup.button variant="danger" x-bind:disabled="saving" @click="confirmDelete()"
            x-text="saving ? 'Menghapus…' : 'Ya, hapus'">Ya, hapus</x-popup.button>
    </x-popup.footer>
</x-popup>
```

## Template: form

```blade
<x-popup id="item-form" show="modal === 'form'" close="requestClose()" busy="saving" size="md">
    <x-slot:title><span x-text="editing ? 'Edit Item' : 'Tambah Item'"></span></x-slot:title>
    <x-slot:description>Isi data item.</x-slot:description>

    <form class="mt-5 flex flex-col gap-4" novalidate @submit.prevent="submit()">
        {{-- field --}}

        <p x-show="formError" x-text="formError" role="alert" class="text-xs text-[#B91C1C]"></p>

        <x-popup.footer class="border-t border-line pt-4">
            <x-popup.button x-bind:disabled="saving" @click="requestClose()">Batal</x-popup.button>
            <x-popup.button variant="primary" type="submit" x-bind:disabled="saving"
                x-text="saving ? 'Menyimpan…' : 'Simpan'">Simpan</x-popup.button>
        </x-popup.footer>
    </form>
</x-popup>
```

## Props `<x-popup>`

| Prop | Isi | Default |
|---|---|---|
| `id` | Awalan id. Judul jadi `{id}-title`, deskripsi `{id}-desc` | wajib |
| `show` | Ekspresi Alpine yang membuka pop up | wajib |
| `close` | Ekspresi untuk menutup (tombol X, Esc, klik di luar) | `closeModal()` |
| `busy` | Ekspresi Alpine: selama true, X / Esc / klik di luar dinonaktifkan | `false` |
| `variant` | `danger`, `warning`, `info`, `success` | tanpa ikon |
| `alert` | Pakai `role="alertdialog"` (untuk hapus dan konfirmasi) | `dialog` |
| `size` | `sm` `md` `lg` `2xl` `3xl` `6xl` | `md` |
| `describedby` | Id lain untuk `aria-describedby` | `{id}-desc` bila ada deskripsi |
| `z` | Kelas z-index. Pakai `z-60` bila muncul di atas pop up lain | `z-50` |

Slot: `title` (wajib), `description`, isi (default), `footer` (baris tetap di bawah, untuk isi panjang seperti tabel).
Atribut lain (`x-data`, `@event.window`, `data-*`) diteruskan ke elemen terluar.

## Tombol `<x-popup.button>`

`variant`: `secondary` (default, untuk Batal/Tutup), `primary` (aksi utama), `danger` (aksi menghapus). Tombol utama selalu paling kanan. Tombol Batal diberi `data-dialog-initial` pada pop up hapus agar fokus awal aman.

## Aturan desain

- Pop up hanya lewat `<x-popup>`. Jangan menambah warna, radius, atau bayangan sendiri.
- Pakai token warna (`bg-surface`, `text-ink`, `border-line`, `bg-soft`). Merah bahaya: `#EF4444` (hover `#DC2626`), teks peringatan `#B91C1C`.
- Pesan error dari server ditaruh di `formError` dengan `role="alert"`, di atas tombol.
- Info dampak (mis. "Masih ada 3 akun") ditaruh dalam kotak `rounded-lg border border-line bg-soft px-4 py-3 text-sm`.
- Teks tombol: kata kerja jelas ("Hapus akun", "Simpan Perubahan"), bukan "OK" / "Ya".
- Saat proses berjalan, kunci tombol dan ganti teks ("Menghapus…", "Menyimpan…").
- Pop up bukan untuk panel samping (drawer) atau dropdown. Keduanya punya pola sendiri.
- Area sentuh HP: tombol X dan tombol aksi otomatis 44 px di bawah 640 px (di desktop 32 px dan 40 px). Jangan membuat tombol pop up sendiri dengan tinggi lebih kecil.

## Daftar pop up yang sudah memakai komponen ini

Settings: akun (tambah/edit/hapus), divisi (tambah/edit/hapus), buang perubahan. Promo: master (form/hapus), kode (form/hapus/konfirmasi/input massal), detail penggunaan. Data Talent: form dan hapus. Manajemen Konten: info Posted, deadline, tutup tanpa menyimpan, hapus baris. Tasklist: Buat Tugas, ringkasan tugas.

Belum: panel samping Detail Tugas, panel Filter (Dashboard), tinjauan kode belum terdaftar (drawer), dropdown periode. Semuanya bukan pop up tengah.

## Panel samping (drawer)

Untuk isi panjang yang menempel di kanan layar pakai `<x-popup.drawer>`, bukan `<x-popup>`. Pola aksesibilitas dan Esc sama.

```blade
<x-popup.drawer id="task-detail" show="detailId !== null" close="closeTask()" size="2xl" x-data="taskDetail">
    <x-slot:title>Detail Tugas</x-slot:title>
    {{-- isi --}}
</x-popup.drawer>
```

Props: `id`, `show`, `close`, `busy`, `size` (`md` `lg` `xl` `2xl`), `z`. Slot `footer` opsional untuk baris aksi tetap di bawah.
Gaya isi: tanpa pill berwarna. Status, prioritas, dan deadline cukup teks; hanya kondisi bermasalah (terlambat, urgent) berwarna merah `#B91C1C`. Pisahkan bagian dengan garis `border-t border-line pt-6`.
Pop up konfirmasi dari dalam drawer pakai `z="z-60"` dan `@keydown.escape.stop` agar Esc hanya menutup pop up.

Sudah memakai drawer: Detail Tugas (Tasklist), Filter Dashboard, Filter Lainnya, Detail Transaksi, Tinjau kode transaksi. Props tambahan: `escape-stop` (Esc ditangani di panel, bukan window), `close-label`, `initial-focus`, `footer-show`, slot `subtitle`.
