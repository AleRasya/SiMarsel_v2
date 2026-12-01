# Dokumentasi UI Modul Create Konten (SAV-37)

Dokumen ini merangkum arsitektur komponen, aturan pemisahan field form, interaksi UI, serta skenario pengujian untuk halaman **Create Konten** di SiMarsel V2 (subtask `SAV-37` pada parent `SAV-11`).

## 1. Struktur File & Komponen

- **Route:** `GET /creative-desk/create-konten` (`creative-desk.create-konten.index`) di [routes/web.php](../routes/web.php), dilindungi middleware `auth` SiMarsel.
- **Navigasi:** Grup menu `CreativeDesk` -> `Create Konten` di [app/View/Components/Sidebar.php](../app/View/Components/Sidebar.php).
- **Blade Views:**
  - [resources/views/pages/create-konten/index.blade.php](../resources/views/pages/create-konten/index.blade.php): Shell utama yang mengelola perpindahan tampilan `worksheet`, `form`, dan `detail` dengan dukungan tema Terang/Gelap (`localStorage`) dan transisi halus.
  - [resources/views/pages/create-konten/components/worksheet.blade.php](../resources/views/pages/create-konten/components/worksheet.blade.php): Daftar konten (tabel 10 kolom untuk Desktop + kartu responsif untuk Mobile), summary strip, bar filter dengan custom popover (Apps, Periode WIB, Status Produksi, Editor, Divisi, Deadline, Reset filter), pagination, dan 5 UI states.
  - [resources/views/pages/create-konten/components/form.blade.php](../resources/views/pages/create-konten/components/form.blade.php): Form Create & Edit untuk Video, Carousel, dan Singlepost, sticky right-rail **Resume konten** (progress kelengkapan + kerangka naskah/slide), validasi inline, dan dialog konfirmasi.
  - [resources/views/pages/create-konten/components/detail.blade.php](../resources/views/pages/create-konten/components/detail.blade.php): Tampilan detail baca untuk 3 tipe konten, banner arsip, info publikasi, slot kontrol produksi & penugasan, serta right-rail **Resume konten** dan **Riwayat Konten**.
- **Frontend State (Alpine.js):**
  - [resources/js/pages/create-konten/index.js](../resources/js/pages/create-konten/index.js): Komponen `createKonten`, koordinasi popover filter, perpindahan view, validasi submit, dan toast notifikasi (`showToast`).
  - [resources/js/pages/create-konten/state.js](../resources/js/pages/create-konten/state.js): Pure helper untuk filter, pembuatan payload terpisah per tipe, validasi form, perhitungan kelengkapan, dan format tanggal WIB.
  - [resources/js/pages/create-konten/fixtures.js](../resources/js/pages/create-konten/fixtures.js): Data awal UI yang mengikuti skema ERD To-Be (`editor_account_id`, `upload_date`, `creative_status`, `talent_name`, `link`, `sheet`, `archived`, `events`).

## 2. Pemisahan Field Form per Tipe Konten

| Bagian | Video | Carousel | Singlepost |
|---|---|---|---|
| Metadata dasar | Apps (wajib), Judul (wajib), Prioritas, Deadline WIB (opsional), Catatan produksi | Apps (wajib), Judul (wajib), Prioritas, Deadline WIB (opsional), Tema Carousel | Apps (wajib), Judul (wajib), Prioritas, Deadline WIB (opsional), Catatan produksi |
| Talent & Status Take | Tersedia (model / on-camera, bukan akun) | Tidak ditampilkan (`null` di payload) | Tidak ditampilkan (`null` di payload) |
| Struktur isi | Info awal/konsep + baris dinamis **Naskah & tahapan Video** (skrip, link footage, catatan editing) | Baris dinamis **Daftar Slide Carousel** (teks slide, arahan visual) | Form statis tanpa tambah baris: Sumber/Referensi, Judul/Hook visual, Arahan Image, Isi & CTA |
| Caption | 2 kolom vertikal: **Caption TikTok** di atas, **Caption Instagram** di bawah | 1 kolom: **Caption Instagram** | 1 kolom: **Caption Instagram** |
| Mode Edit | Tipe konten terkunci (`Tipe terkunci`) | Tipe konten terkunci (`Tipe terkunci`) | Tipe konten terkunci (`Tipe terkunci`) |

## 3. Interaksi Utama & UI States

- **Custom Filter Popover:** Filter `Apps`, `Periode WIB` (preset + mini calendar), `Status Produksi`, `Editor`, `Divisi`, dan `Deadline` memakai popover bergaya kartu dengan indikator pilihan aktif, rotasi chevron, klik di luar untuk menutup, dan tombol `Escape`.
- **5 UI States Worksheet:** `loading` (skeleton), `empty` (belum ada konten), `empty-filter` (tidak ada hasil cocok + Reset), `not-found` (konten tidak ditemukan), dan `error` (pesan gangguan + tombol `Muat Ulang`).
- **Validasi & Konfirmasi Form:**
  - Field wajib `Apps` dan `Judul konten`, serta format tanggal `YYYY-MM-DD` divalidasi sebelum submit dengan banner error dan pesan inline.
  - Menghapus baris tahapan/slide yang sudah terisi memunculkan dialog konfirmasi `Hapus baris?`.
  - Menutup form yang sudah diubah memunculkan dialog konfirmasi `Tutup tanpa menyimpan?`.
- **Batasan Scope (`SAV-37`):**
  - Label UI memakai `Status Produksi` untuk `contents.creative_status` tanpa menambah status baru.
  - Interaksi ubah Editor/badge Divisi/Link Hasil/Status Produksi merupakan scope `SAV-40`; dialog alasan ubah deadline merupakan scope `SAV-44`; integrasi endpoint API CRUD merupakan scope `SAV-38`; deep-link Dashboard merupakan scope `SAV-46`.

## 4. Skenario Pengujian UI

1. **Akses & Navigasi (`tests/Feature/Web/CreateKontenPageTest.php`):**
   - Guest mengakses `/creative-desk/create-konten` -> redirect ke `/login`.
   - Manager & Employee login -> halaman merender sidebar `CreativeDesk` / `Create Konten`, root `x-data="createKonten"`, label `Status Produksi`, 3 tipe konten, `Resume konten`, `Riwayat Konten`, dan dialog konfirmasi.
2. **State, Filter & Payload (`tests/Frontend/create-konten.test.mjs`):**
   - Filter berdasarkan tipe, pencarian kode/judul, Apps, Status Produksi, Editor, Divisi (termasuk `Tanpa Divisi`), dan Deadline.
   - Validasi menolak Apps kosong, Judul kosong, atau format deadline tidak valid.
   - Payload Carousel dan Singlepost selalu mengosongkan `talent_name` dan `talent_status` (`null`) serta tidak membawa field milik tipe lain.
   - Mode Edit mengunci tipe konten dan memetakan field sesuai tipe.
   - Perhitungan progress `Kelengkapan` dan format tanggal WIB berjalan akurat untuk seluruh tipe.
