# Tahap 6 — Settings integrasi Markaz

**Integrasi Markaz** merupakan menu tersendiri di sidebar tepat di bawah Manajemen Organisasi (`/markaz`). URL lama `/settings?tab=markaz` mengarahkan pengguna berwenang ke halaman tersebut. Akses halaman, monitoring, penggantian token, dan manual resync hanya untuk akun aktif Admin, Manager, Employee, Supervisor. Freelance ditolak server, termasuk lewat URL API langsung. Tab Akun dan Divisi pada Manajemen Organisasi mempertahankan policy existing.

## Token

- Token baru, tanggal kedaluwarsa, dan platform untuk cek koneksi wajib diisi. Tanggal menggunakan WIB; token berlaku sampai akhir tanggal tersebut.
- Platform yang dipilih hanya menjadi sampel cek `/api/user-daily` hari ini; bukan pembatas akses token.
- Cek kandidat memakai satu percobaan HTTP, shared rate limit, dan lock HTTP yang sama dengan sync. Tidak mengimpor downloader/transaksi. Jika gagal, token tersimpan sebelumnya dipertahankan. Token tidak ditampilkan kembali, tidak masuk respons API, dan tidak di-flash ke session.
- Setelah cek berhasil, token diganti atomik dan disimpan encrypted dengan model existing. Penggantian bersamaan dilindungi lock.
- Status kedaluwarsa menggunakan tanggal yang dimasukkan pengguna. Pengingat muncul dalam tiga hari terakhir; ini bukan hasil pembacaan masa berlaku dari Markaz. Monitoring tidak melakukan request ke Markaz.
- Penggantian token (`POST /api/markaz/token`) dibatasi **5 permintaan per menit per akun** (`429` dengan header `Retry-After` bila melebihi batas; akun lain tidak terblokir).
- Metadata cek terakhir tersimpan di shared cache 30 hari. Tidak berisi token mentah; respons tidak memuat fingerprint. Cek gagal atas token kandidat ditandai terpisah dari token tersimpan. Metadata bisa hilang jika cache dihapus.

## Manual resync

- Form menerima satu platform, Transaksi/Downloader/keduanya, dan maksimal 7 hari kalender inklusif sejak 1 Januari 2024 sampai hari ini. Maksimal satu permintaan aktif per platform berlaku lintas pengguna.
- Transaksi dipecah per hari; Downloader menjadi satu unit rentang maksimal tujuh hari. Request, unit, dan log attempt dihubungkan sesuai [keputusan 25 November](markaz-manual-requests.md).
- Respons 202 menyatakan request tersimpan dan unit terdaftar, bukan transaksi sumber sudah tersimpan. Jika pengantrean gagal setelah request tersimpan, API mengembalikan 503 yang menjelaskan kondisi tersebut. Tidak ada HTTP Markaz dalam request resync.
- Antrean `markaz-manual` lebih rendah dari `markaz-sync`. Jalankan satu worker dengan urutan berikut:

```bash
php artisan queue:work markaz --queue=markaz-sync,markaz-manual,markaz-reconcile,markaz-backfill --timeout=900
```

- Request baru ditolak selama platform masih memiliki request aktif. Dispatcher manual memakai lock row unit dan transaksi bersama database queue; outbox dicoba kembali scheduler setiap menit. Jangan mengajukan ulang request yang masih aktif.
- Manual resync memperbarui data operasional, tidak menerbitkan ulang snapshot historis. Cycle routine dan snapshot lengkap lama tetap mengikuti tahap 5.
- Deadline unit manual tetap enam jam. Form bukan mekanisme backfill besar sejak 2024; [command backfill dan rekonsiliasi malam](markaz-history.md) tersedia pada tahap 7.

## Monitoring dan batas verifikasi

- Ringkasan menampilkan token, konfigurasi scheduler, jumlah antrean seluruh platform, dan waktu sync terakhir yang berhasil.
- Daftar permintaan manual menampilkan status/progres per pengajuan; rincian menghubungkan unit dengan log retry. Riwayat teknis tetap tersedia dalam bagian yang dapat dibuka.
- Riwayat teknis langsung terlihat tanpa panel lipat; dapat difilter platform, dataset, status, dengan pagination 20 baris. Log baru muncul saat worker mulai, bukan saat request queued. Angka antrean menunjukkan queued/reserved, bukan jaminan worker hidup.
- Status running/success/partial/failed dan counter diambil dari sync_logs. Error yang ditampilkan adalah pesan aman; raw error, token, dan data customer tidak dikirim.
- Refresh otomatis 30 detik hanya ketika tab aktif dan dokumen terlihat. Error refresh mempertahankan riwayat sebelumnya dan menampilkan pesan.
- Test memakai HTTP fake, database queue/cache SQLite, dan tidak mengaktifkan scheduler atau live import. Concurrency lintas proses, MySQL/Redis, kontrak API nyata, serta kapasitas worker tetap memerlukan integration environment aman.

### Hasil verifikasi 24 November 2026

- Full suite: 1.111 test, 1.108 passed, 3 skipped, 8.481 assertions; tidak ada failure. Tiga test concurrency promo memerlukan MySQL. Runner masih mengembalikan exit code 1 meskipun ringkasan passed, sama seperti tahap sebelumnya; tidak diklaim exit-code clean.
- Test khusus Settings: 14 test / 107 assertions lulus, termasuk empat role, penolakan Freelance/akun nonaktif, enkripsi token, kegagalan cek, validasi, deduplikasi, dan pemrosesan database queue nyata dengan HTTP fake.
- Seluruh 23 file test frontend, Vite build, Pint, dan diff check lulus.
- Preview memakai SQLite sementara: desktop 1440 px dan HP 390 px diperiksa, filter monitoring serta kondisi kosong diperiksa lewat browser. Pemeriksaan independen mengonfirmasi perbaikan fokus validasi dan kelengkapan capture; tidak menggantikan integration test API nyata.
