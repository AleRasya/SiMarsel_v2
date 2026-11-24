# Tahap 7 — Rekonsiliasi mingguan dan backfill sejak 2024

Implementasi mengikuti Rancangan Final Penarikan Data Markaz ke SiMarsel v2.2 dan keputusan jadwal pada percakapan. Ini melanjutkan tahap 1–6 pada branch yang sama. Tidak ada perubahan schema/ERD, aturan Dashboard, atau aktivasi integrasi. `docs/transaction-dates-coverage.md` tetap tidak tersedia di branch ini, sebagaimana dicatat pada dokumentasi client.

## Jadwal dan prioritas

- Rekonsiliasi didaftarkan setiap **Senin 01.00 WIB**. Kedua dataset mengambil 30 hari kalender penuh sampai kemarin/Minggu. Contoh test Senin 23 November 2026 menghasilkan 24 Oktober–22 November 2026, inklusif.
- Tanggal, platform, dan cycle dibekukan dalam payload setiap unit. Menunggu beberapa malam tidak menggeser rentang.
- Backfill dan rekonsiliasi hanya **memulai unit pada 01.00 ≤ waktu WIB < 04.00**. Pekerjaan yang terambil di luar jendela dikembalikan ke queue untuk 01.00 berikutnya tanpa HTTP request.
- Pada 04.00 unit yang sudah berjalan boleh selesai dalam timeout existing 900 detik. Unit retry harus memeriksa jendela lagi. Jadi batas ini bukan perintah mematikan proses tepat 04.00 dan bukan izin memulai unit baru setelahnya.
- Worker mengutamakan sync rutin/finalisasi, manual resync operasional, rekonsiliasi, lalu backfill. Pemeriksaan tambahan pada job histori menunda 30 detik jika ada pekerjaan queue lebih tinggi yang sudah siap, termasuk ketika worker salah memilih queue histori saja. Pekerjaan aktif tidak di-preempt.
- `MARKAZ_SYNC_ENABLED=false` tetap default. Rekonsiliasi tidak didaftarkan saat nonaktif, dan job histori yang sudah ada ditunda. Tidak ada pemanggilan API nyata dari proses development ini.

Jalankan **satu worker Markaz** melalui process supervisor dengan urutan queue:

```bash
php artisan queue:work markaz --queue=markaz-sync,markaz-manual,markaz-reconcile,markaz-backfill --timeout=900
```

Cron `schedule:run` setiap menit tetap diperlukan. URL, token, kontrak response dan shared cache/database harus diverifikasi sebelum mengaktifkan integrasi. Worker modul lain tidak perlu diubah.

## Satu command backfill

Rencana tanpa menambahkan job atau melakukan HTTP:

```bash
php artisan markaz:backfill --dry-run
```

Daftarkan seluruh platform dalam rollout, mulai **1 Januari 2024** sampai **kemarin WIB**:

```bash
php artisan markaz:backfill
```

Pilih beberapa platform dan rentang secara sekaligus:

```bash
php artisan markaz:backfill --platform=jadiasn --platform=cerebrum --from=2024-01-01 --to=2024-12-31 --dataset=both
```

- `--platform` dapat diulang. Tanpa opsi tersebut, semua platform pada `MARKAZ_PLATFORMS` dipilih; `MARKAZ_PLATFORMS=*` berarti seluruh master. Platform di luar rollout atau tidak dikenal ditolak sebelum job didaftarkan.
- `--dataset` menerima `transaction`, `downloader`, atau `both` (default).
- `--from` default `2024-01-01`; `--to` default kemarin saat command dijalankan. Input sebelum 2024, tanggal tidak valid, urutan terbalik, atau tanggal melewati hari ini ditolak.
- Transaksi dipecah menjadi satu platform/satu tanggal. Downloader memakai rentang maksimal **31 hari** per platform, sengaja lebih kecil dari batas API 366 hari. Tidak ada array seluruh histori di memori.
- Command hanya mendaftarkan job dan melaporkan jumlah queued/already queued. Tidak menunggu penarikan dan tidak menyatakan data sudah lengkap. Di luar jendela, job pertama tersedia pada 01.00 WIB berikutnya.
- Pendaftaran banyak job bukan transaksi global. Bila queue/database gagal di tengah, kegagalan tetap diteruskan; unit yang sudah queued tetap ada. Reservasi unit yang gagal di-dispatch dilepas. Periksa antrean sebelum mengulang command.

## Resume, duplikasi, dan failure

- `jobs` menyimpan unit tersisa; `sync_logs` menyimpan outcome attempt; `failed_jobs` menyimpan kegagalan akhir. Tidak diperlukan tabel run/progress baru.
- Unit sukses dihapus dari queue oleh Laravel. Unit lain tetap queued/released dan otomatis dilanjutkan oleh worker malam berikutnya. **Tidak perlu menjalankan command lagi untuk melanjutkan pekerjaan yang masih queued.**
- Mengulangi command merupakan permintaan resync baru: unit yang masih queued/running identik dilewati, sedangkan unit yang sudah selesai boleh ditarik kembali. Ini berbeda dari kelanjutan otomatis pekerjaan yang sama.
- Reservasi unique histori dibedakan menurut prioritas/trigger dari job operasional, sehingga job histori yang menunggu malam tidak memblokir pendaftaran sync rutin atau rekonsiliasi yang lebih penting. Semua tetap berbagi lock eksekusi platform/dataset dan lock HTTP global existing; update beririsan tidak berjalan bersamaan.
- Deadline job histori dan TTL unique reservation menggunakan batas teknis **365 hari** sejak didaftarkan, menggantikan deadline enam jam job operasional. Ini pengaman terhadap job tertinggal, bukan estimasi durasi backfill. Jika terlampaui, job gagal secara eksplisit; evaluasi kapasitas dan daftarkan ulang unit terkait.
- Counter kegagalan API dan referensi log attempt job histori disimpan di shared cache tanpa expiry sampai success/failed, sehingga pergantian malam tidak mereset anggaran tiga kegagalan unit. Jangan menghapus shared cache saat job aktif. Timeout, maxExceptions, HTTP retries, shared limiter, dan Retry-After tetap menggunakan tahap 4.
- Error permanen atau retry habis masuk `failed_jobs`. Perbaiki penyebabnya, lalu daftarkan ulang platform/dataset/rentang unit yang gagal melalui command atau form manual resync. Pengulangan transaksi selalu dimulai halaman 1 dan memakai upsert existing. Jangan menganggap unit gagal/partial sebagai lengkap.
- Riwayat memakai trigger `reconciliation`/`backfill`; monitoring Settings tetap menampilkan hasilnya dan ringkasan antrean mencakup keempat queue.

## Data dan snapshot

Transaksi tetap memakai `date_by=created`, seluruh status, pagination maksimal 1.000, identity platform + ID Markaz, mapper tanggal/status dan normalisasi promo tahap 2. Downloader nol tetap berbeda dari request gagal. Rekonsiliasi dapat mengoreksi status/tanggal bayar/current state, termasuk Success yang berubah menjadi Failed.

Job histori tidak menerbitkan snapshot. Snapshot lengkap lama tetap utuh; hasil saat ini dan snapshot cycle rutin berikutnya mengikuti keputusan Dashboard existing. Histori 2024 tidak direkayasa menjadi snapshot keadaan intrahari pada 2024.

### Batas Daily Metrics

Rancangan juga menyebut pencocokan agregat melalui `/api/transaction/daily-metrics`. Client request tahap 1 tersedia, tetapi dokumen IT yang tersedia belum memberi contoh JSON lengkap beserta nesting dan tipe seluruh metrik. **Pencocokan agregat otomatis belum diimplementasikan/diaktifkan pada tahap ini** agar tidak menganggap dua definisi metrik yang berbeda sebagai angka setara. Tahap 7 menjalankan penarikan ulang detail transaksi dan Downloader; tidak mengklaim angka telah lolos pencocokan Daily Metrics. Penyambungan comparator memerlukan kontrak response yang terkonfirmasi dan kesetaraan definisi klaim/grup/tanggal.

## Verifikasi

Test menggunakan HTTP fake dan database queue/cache SQLite disposable. Mencakup jadwal Senin/WIB, rentang 30 hari inklusif, rollout, command sejak 2024/tahun kabisat, dry-run tanpa write, input invalid, delay sebelum 01.00/setelah 04.00, unit berjalan melewati 04.00, resume malam berikutnya tanpa mengulang sukses, prioritas worker, deduplikasi lintas malam, counter retry lintas malam, status terkoreksi, dan snapshot lama tetap identik.

Concurrency lintas proses/server, MySQL/Redis, sinyal timeout OS, rilis/kontrak API nyata, kapasitas queue untuk seluruh platform sejak 2024, serta durasi cycle tidak dibuktikan oleh test SQLite. Semua memerlukan integration/capacity test yang aman sebelum aktivasi. Tidak ada live import atau backfill nyata dijalankan untuk test.

Hasil 24 November 2026: test histori 17 passed / 94 assertions; seluruh test terkait Markaz 189 passed / 1.341 assertions; full suite 1.128 test, 1.125 passed, 3 skipped, 8.575 assertions, tanpa failure. Tiga test concurrency promo memerlukan MySQL. Runner PHP tetap menghasilkan exit code 1 meskipun laporan passed, sebagaimana tahap sebelumnya; tidak diklaim exit-code clean. Pint dan `git diff --check` lulus. Frontend tidak berubah pada tahap ini.
