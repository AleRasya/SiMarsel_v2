# Design SiMarsel V2

Dokumen ini wajib dibaca sebelum mengubah apa pun yang terlihat pengguna: Blade, CSS, JavaScript UI, teks antarmuka, grafik, tabel, form, toast, dan dialog. Isinya aturan, bukan saran. Kalau sebuah tiket atau desain yang disetujui bertentangan dengan dokumen ini, sebutkan konfliknya di PR dan tanyakan ke reviewer. Jangan diam-diam memilih salah satu.

Semua token di sini diambil dari `resources/css/app.css` per 28 Desember 2026. Kalau token di `app.css` berubah, perbarui dokumen ini di PR yang sama.

## 1. Arah

SiMarsel adalah alat kerja internal Cerebrum. Penggunanya manajer, supervisor, dan staf yang membuka aplikasi setiap hari untuk membaca angka penjualan, mengelola promo, mengisi worksheet konten, dan memindahkan tugas. Mereka datang untuk mengambil keputusan, bukan untuk melihat dekorasi.

Pembacaan desain: aplikasi data internal untuk manajer dan staf Marketing Sales, gaya tenang dan padat informasi, dial ENERGY 1 / RHYTHM 2 / MOTION 1.

| Dial | Nilai | Artinya di SiMarsel |
|---|---|---|
| ENERGY | 1 | Tenang. Angka, tabel, dan status yang menonjol, bukan latar atau hiasan. |
| RHYTHM | 2 | Konsisten antarhalaman, dengan variasi hanya kalau isi halamannya memang berbeda (dashboard KPI tidak harus sama dengan worksheet). |
| MOTION | 1 | Hanya umpan balik: klik, buka panel, buka dropdown. Tidak ada animasi masuk halaman atau gerak berulang. |

Identitas visual SiMarsel datang dari tiga hal yang diulang di semua halaman:

1. Biru baja `primary` `#3d5a80` sebagai satu-satunya warna aksi.
2. Header tabel berwarna biru logo (`sidebar-accent`) dengan teks putih.
3. Metadata ditulis sebagai satu baris teks biasa dengan pemisah ` · `, bukan deretan label berwarna.

Uji akhirnya: kalau logo dan nama SiMarsel diganti, halaman harus tetap terasa seperti SiMarsel karena tiga hal di atas, bukan karena template.

## 2. Larangan keras

Daftar ini berlaku untuk setiap kode UI baru dan setiap baris yang disentuh di file lama. Melanggar salah satunya berarti PR belum siap.

1. **Dilarang pill.** Tidak ada elemen berbentuk kapsul (`rounded-full`) yang berisi teks, baik tombol, label, status, kategori, brand, role, maupun tab. Pengecualian ada di bagian 5.3.
2. **Dilarang label berwarna untuk metadata.** Kategori, brand, platform, divisi, role, tipe konten, dan modul ditulis sebagai teks biasa berwarna `muted` dalam satu baris meta, dipisah ` · `. Contoh: `Tasklist · SEO - Artikel · JadiASN`. Kalau dua nilai berulang (misalnya `SEO` dan `SEO - Artikel`), tulis yang lebih lengkap saja.
3. **Dilarang badge di atas judul.** Tidak ada label kecil di atas `h1` atau judul kartu yang mengulang isi judul.
4. **Dilarang titik status dekoratif.** Titik warna hanya boleh menandai keadaan nyata (misalnya belum dibaca). Tanpa glow, tanpa denyut berulang.
5. **Dilarang garis warna di tepi kiri** kartu, baris, atau judul sebagai hiasan.
6. **Dilarang gradien, glow, glassmorphism, pola grid, dan blob** sebagai latar. SiMarsel tidak punya gradien di identitasnya.
7. **Dilarang emoji** di teks antarmuka, judul, tombol, dan toast.
8. **Dilarang em dash** (karakter U+2014) di teks antarmuka, dokumen, komentar kode, commit, dan PR. Pakai koma, titik, titik dua, atau tanda kurung.
9. **Dilarang angka, nama, atau data karangan.** Mockup, fixture tampilan, dan contoh di dokumentasi memakai data yang jelas contoh (`[DATA NYATA]`, `Nama Anda`) atau data dari seeder yang memang ada. Statistik tanpa sumber tidak ditampilkan.
10. **Dilarang kontrol mati.** Tombol, tautan, dan menu yang belum punya fungsi tidak ditampilkan. Tidak ada tautan sidebar ke halaman yang belum ada.
11. **Dilarang warna hex langsung di kode baru** (`text-[#3D5A80]`, `darkMode ? '#..' : '#..'`). Pakai token di bagian 3. Kalau token yang dibutuhkan belum ada, tambahkan di `app.css` untuk dua tema sekaligus.
12. **Dilarang `outline: none` tanpa pengganti fokus** yang terlihat.
13. **Dilarang menambal CSS lewat skrip** (`str.replace` pada file CSS atau Blade). Ubah langsung di sumbernya.

## 3. Warna

### 3.1 Palet inti

Tiga peran warna saja: netral untuk permukaan dan teks, `primary` untuk aksi, dan warna status untuk keadaan. Tidak ada warna aksen keempat.

| Token Tailwind | Terang | Gelap | Dipakai untuk |
|---|---|---|---|
| `canvas` | `#ffffff` | `#0f141a` | Latar halaman |
| `surface` | `#f0f4f8` | `#18212b` | Kartu, panel, dialog, drawer, popover |
| `soft` | `#d9e3ee` | `#0e141b` | Kotak di dalam kartu, hover baris, opsi dropdown saat disorot |
| `field` | `#f8fafc` | `#0c1117` | Isi input. Di form `.ck-form` terang menjadi `#ffffff` |
| `line` | `#aebdd0` | `#4d627b` | Garis pemisah dan border kartu |
| `field-line` | `#b8c4d4` | `#41556e` | Border input (lihat 3.4, belum lolos 3:1) |
| `ink` | `#1e293b` | `#e8edf2` | Teks utama, angka KPI |
| `label` | `#55616f` | `#94a3b8` | Label field, judul kolom kecil, teks sekunder di atas `soft` |
| `muted` | `#5f6b7a` | `#9aa6b2` | Baris meta, waktu, keterangan |
| `primary` | `#3d5a80` | `#4a6f9f` | Tombol utama, tautan, item terpilih, fokus |
| `primary-hover` | `#2f4766` | `#3d5f8c` | Hover dan tekan tombol utama |
| `primary-soft` | `#e8eef5` | `#1e2a38` | Latar item terpilih di daftar, opsi aktif |
| `navy` | `#0f2340` | `#5b8bd0` | Hover tombol yang sudah `primary-hover`, aksen grafik |

Sidebar punya token sendiri: `sidebar` (`#f0f4f8` / `#18212b`), `sidebar-line`, `sidebar-text`, `sidebar-muted`, `sidebar-accent` (`#3d5a80` / `#8fb0d6`), `sidebar-accent-text` (`#ffffff` / `#151b22`), `sidebar-soft`. Token ini juga dipakai header tabel.

Kartu KPI memakai `tile`, `tile-line`, `tile-label`, `tile-sub`.

Teks `text-primary` di tema gelap otomatis menjadi `#8fb0d6` (aturan di `app.css`). Jangan tulis ulang warnanya.

### 3.2 Warna status

Status selalu ditulis sebagai teks berwarna, ditambah ikon untuk `danger` dan `warning`. Warna status tidak dipakai sebagai latar penuh, kecuali kotak peringatan form yang memang memuat pesan (misalnya `bg-red-50` dengan teks error).

| Peran | Kelas | Terang | Gelap | Contoh pemakaian |
|---|---|---|---|---|
| danger | `text-red-700` | `#b91c1c` | `#fca5a5` | Error validasi, gagal sinkron, tenggat lewat |
| warning | `text-amber-700` | `#b45309` | `#fcd34d` | Pengingat tenggat, token Markaz hampir habis |
| info | `text-sky-700` | `#0369a1` | `#7dd3fc` | Pemberitahuan netral yang perlu dibaca |
| success | `text-emerald-700` | `#047857` | `#6ee7b7` | Tersimpan, berhasil, sudah diposting |
| urgent (Creative Desk) | belum ada token | `#cf0f47` | `#ff6b8e` | Prioritas Urgent di worksheet dan antrian |

Warna gelap di kolom keempat sudah dipetakan di `app.css`, jadi cukup pakai kelasnya.

`urgent` masih ditulis sebagai hex di `create-konten` dan `creativedesk`. PR berikutnya yang menyentuh file itu wajib menambahkan token `--color-urgent` di dua tema lalu menggantinya.

### 3.3 Kontras yang sudah diukur

Diukur dengan `contrast-check.py` (rumus WCAG 2.x). Teks normal wajib 4.5:1, teks besar (18px ke atas) dan batas komponen wajib 3:1.

| Pasangan | Rasio | Hasil |
|---|---|---|
| `ink` di `canvas` / `surface` / `soft` | 14.63 / 13.24 / 11.27 | Lolos |
| `muted` di `canvas` / `surface` | 5.43 / 4.91 | Lolos |
| `muted` di `soft` | 4.18 | **Gagal.** Di atas `soft`, pakai `label` (4.86) |
| `label` di `surface` | 5.71 | Lolos |
| `primary` di `canvas` / `surface` / `primary-soft` | 7.06 / 6.39 / 6.05 | Lolos |
| putih di `primary` / `primary-hover` | 7.06 / 9.48 | Lolos |
| status terang di `surface` (danger, warning, info, success) | 5.85 / 4.54 / 5.37 / 4.96 | Lolos. `warning` mepet, jangan dipakai di atas `soft` |
| urgent `#cf0f47` di `surface` | 4.98 | Lolos |
| gelap: `ink` / `muted` / `label` di `surface` | 13.81 / 6.56 / 6.34 | Lolos |
| gelap: `#8fb0d6` di `surface` | 7.24 | Lolos |
| gelap: putih di `primary` | 5.17 | Lolos |
| gelap: status di `surface` | 8.57 / 11.28 / 9.75 / 10.67 | Lolos |

Pasangan baru yang tidak ada di tabel wajib diukur dulu, lalu ditambahkan ke tabel ini di PR yang sama. Jangan menyimpulkan lolos dari mata.

### 3.4 Batas komponen yang belum lolos

Border kartu dan input belum mencapai 3:1:

| Pasangan | Rasio |
|---|---|
| `line` di `canvas` | 1.91 |
| `field-line` di `field` | 1.69 |
| `.ck-form` `#8a9bb5` di putih | 2.82 |
| gelap: `line` di `surface` | 2.59 |
| gelap: border input `#3f5269` di `soft` | 2.31 |

Aturannya:

- Garis pemisah dan border kartu boleh tetap `line`, karena tidak menjadi satu-satunya penanda komponen.
- Border input, checkbox, dan tombol sekunder wajib 3:1. Token yang disiapkan: `--color-control-line` terang `#73849c` (3.81 di putih, 3.45 di `surface`) dan gelap `#62768f` (3.49 di `surface`, 3.97 di `soft`). Token ini belum ada di `app.css`. PR pertama yang menyentuh form menambahkannya, lalu input yang disentuh pindah ke token itu.
- Saat input fokus, border berubah ke `primary` dan muncul `ring-2 ring-primary/20`, seperti komponen `x-dropdown`.

### 3.5 Warna grafik

Grafik Chart.js saat ini memakai `#3b5b8c` (seri utama), `#059669` (seri kedua atau naik), `#f59e0b` (seri ketiga atau peringatan), `#94a3b8` (pembanding atau periode lalu), dan garis grid `#e3e6ea`.

- Maksimal empat seri dalam satu grafik. Lebih dari itu, pecah grafiknya atau pakai tabel.
- Seri periode pembanding selalu `#94a3b8` dengan garis putus-putus, supaya terbaca tanpa melihat legenda warna.
- Judul grafik menyebut pertanyaannya, misalnya "Revenue promo per hari, 30 hari terakhir", bukan "Overview".
- Tema gelap saat ini membalik canvas dengan `filter: invert(0.9) hue-rotate(180deg)`. Itu jalan pintas. Grafik baru boleh tetap memakainya, tapi kalau warnanya terlihat salah di tema gelap, beri warna gelap sendiri dan hapus filter untuk grafik itu.

## 4. Tipografi

Font tunggal: **Instrument Sans** (`--font-sans`). Alasannya: sudah dimuat aplikasi, angkanya jelas di tabel padat, dan bentuknya tidak sama dengan Inter yang jadi default banyak aplikasi. Jangan menambah font kedua. Monospace hanya untuk kode promo, ID teknis, dan token, dengan `font-mono` bawaan sistem.

| Peran | Kelas | Ukuran | Berat |
|---|---|---|---|
| Judul halaman `h1` | `text-2xl font-bold tracking-tight text-ink` | 24px | 700 |
| Judul halaman di mobile | `text-xl sm:text-2xl` | 20px | 600 sampai 700 |
| Judul kartu `h2` | `text-sm font-semibold text-ink` | 14px | 600 |
| Angka KPI | `text-2xl font-bold tabular-nums` (`text-3xl` hanya untuk satu KPI utama per layar) | 24px | 700 |
| Teks isi, sel tabel, input | `text-sm` | 14px | 400 |
| Label field, tombol kecil | `text-xs font-semibold` atau `text-sm font-medium` | 12 sampai 14px | 500 sampai 600 |
| Baris meta, waktu | `text-xs text-muted` | 12px | 400 |
| Teks paling kecil | `text-[11px]` | 11px | 400 sampai 600 |

Aturannya:

- Tidak ada teks di bawah 11px. `text-[10px]` dan `text-[9px]` yang masih ada adalah utang (bagian 11).
- Semua angka yang dibandingkan antarbaris (tabel, KPI, persentase) memakai `tabular-nums`.
- Tidak ada label huruf kapital semua dengan tracking lebar (`HOW IT WORKS`). Judul dan label memakai huruf kapital di awal kalimat saja. Singkatan tetap kapital (KPI, AOV, QC, PIC).
- Hierarki dibuat dari ukuran dan berat, bukan dari warna baru.

## 5. Bentuk

### 5.1 Radius

| Token | Nilai | Dipakai untuk |
|---|---|---|
| `rounded-panel` | 14px | Kartu, panel, dialog, drawer desktop |
| `rounded-xl` | 12px | Popover, daftar dropdown, toast |
| `rounded-lg` | 8px | Tombol, input, select, kotak di dalam kartu, wadah segmented control |
| `rounded-md` | 6px | Item segmented control, penghitung angka, opsi di dalam daftar |
| `rounded-sm` | 4px | Swatch legenda grafik, checkbox |

Radius menandai tingkat. Elemen di dalam kartu tidak boleh punya radius lebih besar dari kartunya.

### 5.2 Bayangan

Komponen yang diam di halaman tidak memakai bayangan. Kartu dibedakan dengan `surface` dan border `line`.

Bayangan hanya untuk lapisan yang melayang di atas halaman:

- Daftar dropdown dan popover: `box-shadow: 0 12px 32px rgb(23 33 43 / 0.14)` (sudah dipakai `::picker(select)` dan `.ck-select-list`).
- Dialog dan drawer: `shadow-lg`.
- Toast: bayangan dari `toast.css`.

### 5.3 Kapan `rounded-full` boleh

`rounded-full` hanya untuk bentuk yang memang bulat dan tidak berisi teks label:

- Foto profil atau inisial dalam lingkaran.
- Track dan knob toggle switch.
- Batang progres (`h-1.5`).
- Titik status 6 sampai 8px yang menandai keadaan nyata.
- Penghitung angka belum dibaca di lonceng (berisi angka saja, maksimal `99+`).

Di luar lima itu, pakai radius dari tabel 5.1.

## 6. Komponen

### 6.1 Tombol

| Varian | Kelas inti | Kapan |
|---|---|---|
| Utama | `inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-primary px-4 text-sm font-semibold text-white hover:bg-primary-hover` | Satu per area kerja: simpan, buat, kirim |
| Sekunder | `h-11 rounded-lg border border-line bg-white px-4 text-sm font-semibold text-ink hover:bg-soft` | Batal, ekspor, aksi pendamping |
| Teks | `text-sm font-semibold text-primary hover:underline` | Aksi ringan di dalam kartu ("Tandai semua dibaca") |
| Bahaya | `bg-red-600 text-white hover:bg-red-700` (pola yang ada) atau teks `text-red-700` | Hapus, lepas PIC. Selalu lewat dialog konfirmasi |

- Tinggi 44px (`h-11`) di mobile. Di layar `sm` ke atas boleh `sm:h-9` untuk toolbar padat.
- Semua tombol punya `focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary`.
- Tombol nonaktif: atribut `disabled` dan `disabled:cursor-not-allowed disabled:opacity-50`.
- Tombol bahaya berlatar penuh belum aman di tema gelap: `bg-red-600` dipetakan ke `#f87171`, dan teks putih di atasnya hanya 2.77:1. Di tema terang, putih di `#dc2626` 4.83:1 dan di `#b91c1c` 6.47:1. PR pertama yang menyentuh tombol bahaya menambahkan token `--color-danger-solid` (`#b91c1c` di dua tema, putih di atasnya 6.47:1) dan memakainya.
- Tombol ikon saja wajib `aria-label`, ikonnya `aria-hidden="true"` (sudah otomatis di `x-icon`).
- Tidak ada panah dekoratif (`→`) di tombol.
- Label tombol menyebut aksinya: "Simpan konten", "Tambah baris", "Lihat tugas". Bukan "Submit", "Klik di sini", "Mulai".

### 6.2 Input dan form

- Setiap field punya `<label>` yang terlihat. Placeholder bukan pengganti label.
- Tinggi input sama dengan tombol di baris yang sama (`h-11`, atau `sm:h-9` di toolbar).
- Error ditulis sebagai teks `text-red-700` di bawah field, berisi apa yang salah dan cara memperbaikinya. Border merah saja tidak cukup.
- Pesan error dari server ditampilkan apa adanya kalau sudah berbahasa Indonesia yang jelas. Kalau belum, petakan di `describe...Error` milik halaman.
- Pilihan memakai `<select>` biasa (sudah bergaya lewat `appearance: base-select` dan fallback `select.js`) atau `x-dropdown`. Jangan membuat dropdown baru.

### 6.3 Tabel

- Header: `bg-sidebar-accent text-sidebar-accent-text` (sudah otomatis lewat `app.css` untuk `thead th`).
- Isi: latar `#fbfdff` terang dan `#222d3b` gelap (otomatis).
- Kolom dipilih dari keputusan yang diambil di tabel itu. Kolom penentu diletakkan di kiri.
- Angka rata kanan dan `tabular-nums`. Teks rata kiri.
- Tabel lebar di mobile dibungkus wadah `overflow-x-auto` dengan kolom pertama `sticky`. Halaman sendiri tidak boleh ikut bergeser horizontal.
- Status di sel ditulis sebagai teks berwarna status (bagian 3.2), bukan kapsul.

### 6.4 Kartu dan panel

- Kartu: `rounded-panel border border-line bg-surface p-5`. Tanpa bayangan.
- Kotak di dalam kartu memakai `rounded-lg` dan otomatis berlatar `soft`.
- Kartu KPI tidak harus sama besar. KPI utama halaman (misalnya Revenue Promo dan Transaksi Promo di `/promo`) boleh lebih besar dari KPI pendukung.
- Jangan membuat deretan kartu identik hanya untuk mengisi baris.

### 6.5 Segmented control dan tab

- Wadah: `inline-flex rounded-lg border border-line p-1`.
- Item: `rounded-md px-3 text-xs font-semibold`, tinggi 44px di mobile (`h-11 sm:h-9`).
- Item terpilih: `bg-primary text-white` dan `aria-pressed="true"` (atau `role="tab"` dengan `aria-selected`).
- Di mobile, kalau item tidak muat, wadah `overflow-x-auto`. Jangan mengecilkan teks di bawah 12px.

### 6.6 Label dan penghitung

Satu-satunya label berlatar yang masih boleh:

- **Penghitung angka**: `rounded-md bg-primary-soft px-2 py-0.5 text-xs font-semibold tabular-nums text-primary-hover`, berisi angka saja (jumlah tab, jumlah belum dibaca).
- **Penanda diri**: teks "Anda" di tabel akun boleh memakai bentuk yang sama karena menandai keadaan nyata (baris milik pengguna yang login).

Role di sidebar dan header, kategori, brand, platform, tipe konten, dan status ditulis sebagai teks biasa. Contoh benar dan salah:

| Benar | Salah |
|---|---|
| `Tasklist · SEO - Artikel · JadiASN` sebagai satu baris `text-xs text-muted` | Tiga kapsul berwarna `Tasklist`, `SEO`, `JadiASN` |
| Teks `Pengingat` berwarna `text-amber-700` di baris meta | Kapsul kuning bertuliskan `PENGINGAT` |
| `Gagal sinkron` berwarna `text-red-700` dengan ikon `alert` | Titik merah berdenyut di samping judul |

### 6.7 Ikon

- Hanya lewat `<x-icon name="..." />` (`resources/views/components/icon.blade.php`). Ikon baru ditambahkan sebagai path di komponen itu, satu gaya: garis 1.7, ujung bulat, kotak 24.
- Ukuran bawaan `size-4`. Di tombol besar boleh `size-5`. Ikon status di daftar `size-4`.
- Ikon harus berhubungan dengan isinya (`calendar` untuk tenggat, `alert` untuk gagal). Kalau tidak ada yang cocok, jangan pakai ikon.
- Tidak ada ikon sparkle, bintang, petir, atau robot sebagai hiasan fitur. Path `bot` di `x-icon` saat ini tidak dipakai di mana pun. Jangan dipakai sebagai hiasan.

### 6.8 Dialog, drawer, toast

- Dialog: `rounded-panel border border-line bg-surface p-5 shadow-lg`, lewat `createDialogManager` (`resources/js/components/dialog.js`). Escape menutup, fokus kembali ke pemicunya.
- Drawer: panel kanan di desktop, panel bawah setinggi maksimal 88% layar di mobile. Acuannya drawer notifikasi di PR #246.
- Toast: lewat `showToast()` (`resources/js/components/toast.js`). Satu toast menyampaikan satu kejadian. Toast error memakai `role="alert"`. Jangan memakai toast untuk error validasi form, karena error itu ditulis di samping field.

### 6.9 Sidebar dan navigasi

- Item aktif: `bg-sidebar-accent text-sidebar-accent-text` dan `aria-current="page"`.
- Submenu bisa dibuka tutup dengan tombol ber-`aria-expanded`.
- Di mobile, sidebar dibuka dari tombol berlabel di header. Escape menutup, fokus kembali ke tombol.
- Setiap item menuju halaman yang ada dan boleh diakses role pengguna. Menu yang tidak boleh diakses disembunyikan, dan servernya tetap menolak.

## 7. Tata letak dan responsif

- Breakpoint memakai bawaan Tailwind: `sm` 640px, `lg` 1024px, `xl` 1280px. `max-[359px]` hanya untuk perbaikan layar sangat sempit.
- Tiga keadaan wajib dicek: di bawah 640px (satu kolom), 640 sampai 1023px (dua kolom kalau isinya muat), 1024px ke atas (tata letak penuh dengan sidebar).
- Tidak boleh ada scroll horizontal di halaman pada lebar 360px. Tabel dan grafik lebar boleh bergeser di dalam wadahnya sendiri.
- Target sentuh minimal 44 x 44px di mobile, dengan jarak antartarget.
- Jarak memakai skala Tailwind 4px. Antarbagian di halaman `space-y-6`, di dalam kartu `space-y-4`, antar-field `gap-3` atau `gap-4`. Di mobile, padding kartu boleh turun ke `p-4`.
- Satu layar punya satu fokus: angka atau daftar yang paling menentukan keputusan pengguna. Sisanya mengikuti.
- Tinggi penuh layar memakai `dvh`, bukan `vh`.

## 8. Tema gelap

- Tema diatur lewat `data-ck-theme="dark"` di `<html>`. Dua tema wajib berfungsi untuk setiap perubahan.
- Kode baru hanya memakai token, sehingga tema gelap ikut otomatis. Ternary `darkMode ? '...' : '...'` dengan hex tidak boleh ditambah lagi.
- Setiap PR UI menyertakan screenshot terang dan gelap untuk bagian yang berubah.

## 9. Gerak

| Gerak | Nilai | Sumber |
|---|---|---|
| Panel atau konten muncul | `ck-appear` 200ms, `cubic-bezier(0.16, 1, 0.3, 1)`, geser 6px | `app.css` |
| Tombol ditekan | `scale: 0.98`, 150ms | `app.css` |
| Daftar dropdown | 150ms buka, 100ms tutup | `app.css`, `x-dropdown` |
| Baris baru di tabel | `ck-row-enter` 240ms | `app.css` |

- Semua gerak di luar umpan balik dibungkus `prefers-reduced-motion: no-preference`.
- Gerak berulang hanya boleh selama data dimuat (spinner, `animate-shimmer`) dan berhenti saat data datang. Tidak ada `animate-pulse` atau `animate-bounce` untuk menarik perhatian.
- Tidak ada animasi masuk halaman, parallax, atau gerak saat scroll.

## 10. Teks antarmuka

- Bahasa Indonesia. Istilah bisnis yang sudah dipakai tim tetap (Revenue, AOV, QC, PIC, Worksheet, Board).
- Huruf kapital di awal kalimat untuk judul, label, dan tombol. Nama fitur yang sudah baku tetap (Manajemen Konten, Creative Desk, Tasklist).
- Kalimat langsung menyebut hal yang terjadi: "Konten tersimpan.", "Token Markaz berlaku sampai 30 Des 2026". Tanpa "Yuk", "Wah", tanda seru berderet, atau janji pemasaran.
- Angka memakai format `id-ID` (`Intl.NumberFormat('id-ID')`): `Rp1.250.000`, `12,5%`. Tanggal `28 Des 2026`, jam `14.05 WIB`. Zona waktu selalu WIB.
- Kosong, memuat, dan gagal punya teks sendiri:

| Keadaan | Wajib berisi | Contoh dari aplikasi |
|---|---|---|
| Kosong | Kenapa kosong dan, kalau ada, satu aksi untuk mengisinya | "Belum ada divisi", "Belum ada platform" |
| Memuat | Kerangka atau spinner dengan teks yang menyebut isinya | "Memuat tugas", "Memuat status token" |
| Gagal | Apa yang gagal dan tombol untuk mencoba lagi | "Gagal memuat daftar divisi" + tombol "Muat ulang" |
| Tidak berhak | Penjelasan tanpa detail teknis | "Anda tidak memiliki akses untuk tindakan ini." |
| Sudah dihapus | Penjelasan singkat | "Tugas tidak ditemukan atau sudah dihapus." |

- Pesan teknis (SQLSTATE, nama tabel, stack trace, URL internal) tidak pernah tampil ke pengguna.

## 11. Utang desain yang sudah diketahui

Bagian kode di bawah melanggar dokumen ini. Jangan disalin. PR yang menyentuh file tersebut wajib memperbaiki bagian yang disentuhnya.

| Lokasi | Masalah | Perbaikan |
|---|---|---|
| `pages/creativedesk/components/filter-bar.blade.php`, `target-header.blade.php` | Segmented control `rounded-full` | Wadah `rounded-lg`, item `rounded-md` (6.5) |
| `pages/create-konten/components/worksheet.blade.php` (baris toggle tampilan) | Segmented control `rounded-full` | Sama seperti di atas |
| `pages/performance/components/performance-transactions.blade.php` | Status sebagai kapsul `rounded-full ring-1` | Teks berwarna status (3.2) |
| `pages/performance/components/sales-summary-card.blade.php`, `performance-payment-method.blade.php`, `performance-product-type.blade.php` | Catatan sebagai kapsul kuning `rounded-full border-amber-300` | Teks `text-amber-700` dengan ikon `alert` |
| `components/sidebar.blade.php`, `layouts/dashboard.blade.php` | Role sebagai label berlatar | Teks `text-xs text-sidebar-muted` |
| `pages/promo/...`, `pages/settings/...` (`rounded-md bg-primary-soft px-2 py-0.5`) | Label berlatar untuk nilai yang bukan angka | Teks biasa, kecuali penghitung angka dan "Anda" (6.6) |
| `pages/create-konten/...`, `pages/creativedesk/...` | Hex langsung dan ternary `darkMode` | Token (bagian 3), termasuk `--color-urgent` |
| Semua file dengan `text-[10px]` atau `text-[9px]` | Teks di bawah 11px | Minimal `text-[11px]` |
| Border input di seluruh form | Kontras 1.69 sampai 2.82 | `--color-control-line` (3.4) |
| Tombol bahaya `bg-red-600 text-white` | Tema gelap 2.77:1 | `--color-danger-solid` (6.1) |
| Tombol "Muat Ulang" (7 tempat) | Huruf kapital di tengah label | "Muat ulang" (bagian 10) |

Kalau menemukan pelanggaran lain, tambahkan barisnya di tabel ini.

## 12. Cek sebelum PR UI

Isi daftar ini di deskripsi PR. Setiap butir dijawab dengan bukti, bukan centang kosong.

- [ ] Tidak ada pill, label berwarna untuk metadata, badge di atas judul, titik dekoratif, garis tepi kiri, gradien, emoji, atau em dash (bagian 2).
- [ ] Warna hanya dari token. Pasangan warna baru sudah diukur dan dicatat di 3.3.
- [ ] Teks terkecil 11px, angka memakai `tabular-nums`.
- [ ] Diuji di lebar 360px, 768px, dan 1280px. Tidak ada scroll horizontal halaman.
- [ ] Diuji di tema terang dan gelap, screenshot dilampirkan.
- [ ] Bisa dipakai dengan keyboard saja: Tab berurutan, Enter dan Space mengaktifkan, Escape menutup dialog, fokus terlihat.
- [ ] Keadaan kosong, memuat, dan gagal ada dan teksnya sesuai bagian 10.
- [ ] Tidak ada kontrol mati dan tidak ada data karangan.
- [ ] `npm run build` dan `npm run test:frontend` lulus.
- [ ] Kalau menyentuh file di bagian 11, bagian yang disentuh sudah diperbaiki dan barisnya diperbarui.
