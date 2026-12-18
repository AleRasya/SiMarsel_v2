# Inventaris dropdown

Acuan desain: panel `bg-surface`, sudut `rounded-xl`, opsi terpilih `bg-primary-soft` dengan tanda centang (gaya `<select>` di `resources/css/app.css` dan `resources/views/components/dropdown.blade.php`).

## `<select>` (33)

Chrome dan Edge memakai gaya `base-select` di `app.css`. Browser tanpa dukungan itu (Firefox, Safari) memakai `resources/js/components/select.js`, yang menampilkan tombol dan daftar bergaya sama di atas `<select>` asli. Nilai, validasi, dan payload tidak berubah. Status: selesai.

| Halaman | Field | Jumlah |
|---|---|---|
| Create Konten, form | `form-create-pic` | 1 |
| Dashboard CreativeDesk, Kontribusi PIC | `data-contribution-{field}` | 1 |
| Dashboard, filter utama | `{id}`, `{id}` | 2 |
| Dashboard, Performa Produk | `product-performance-sort` | 1 |
| Dashboard, Waktu Pembelian | `setDay` | 1 |
| Promo, filter Analisis | `promo-analysis-mode`, `promo-analysis-month`, `promo-analysis-year` | 3 |
| Promo, modal tambah banyak kode | `row.{column}` | 1 |
| Promo, filter Kelola Kode | `promo-code-platform-filter` | 1 |
| Promo, modal kode | `promo-code-platform`, `promo-code-funnel`, `promo-code-source` | 3 |
| Pengaturan, filter akun | `filterDivision` | 1 |
| Pengaturan, modal akun | `{mode}-role_id`, `{mode}-division_id` | 2 |
| Markaz, Permintaan | `markaz-request-platform` | 1 |
| Markaz, token, tarik ulang, riwayat | `markaz-token-platform_id`, `markaz-resync-platform_id`, `markaz-resync-dataset`, `markaz-filter-platform`, `markaz-filter-dataset`, `markaz-filter-status` | 6 |
| Tasklist, modal Buat Tugas | `create-task-category`, `create-task-platform`, `create-task-priority`, `create-task-division` | 4 |
| Tasklist, detail tugas | `edit-category`, `edit-platform`, `edit-priority`, `assign-division` | 4 |
| Tasklist, linimasa | `timeline-division` | 1 |

## Panel buatan sendiri

| Halaman | Dropdown | Status |
|---|---|---|
| Dashboard, filter utama | Platform (pilihan ganda) | Disesuaikan, sebelumnya putih |
| Promo, filter Analisis | Platform, Metode pembayaran (pilihan ganda) | Disesuaikan, sebelumnya putih |
| Dashboard, Daftar Transaksi | Status (pilihan ganda) | Disesuaikan, sebelumnya putih |
| Tasklist, toolbar | `x-dropdown` (tampilan, cakupan, divisi, PIC, prioritas, status, periode) | Sudah sesuai |
| Create Konten | Filter worksheet dan pilihan di form serta detail | Sudah sesuai |
| Dashboard CreativeDesk | Apps, Periode | Sudah sesuai |
