# Manual resync dan perbaikan hasil audit — keputusan 25 November 2026

Keputusan ini memperbarui ketentuan manual resync pada rancangan v2.2. Branch tetap `feat/markaz-api-client`. Tidak ada live import atau aktivasi integrasi dalam pengerjaan ini.

## Aturan permintaan

- Form menerima satu platform, dataset Transaksi/Downloader/keduanya, serta maksimal **7 hari kalender inklusif** sejak 1 Januari 2024 sampai hari ini. Contoh 1–7 November diterima; 1–8 November ditolak backend.
- Maksimal **satu permintaan manual aktif per platform untuk seluruh pengguna**, termasuk rentang/dataset berbeda. Platform lain tetap boleh menerima permintaan.
- `queued` dan `running` adalah status aktif. Permintaan berakhir `success`, `partial`, atau `failed` setelah semua pekerjaan terminal. Retry otomatis belum merupakan kegagalan akhir.
- Backfill besar tetap melalui command developer pada 01.00–04.00 WIB. Sync rutin tetap queue prioritas pertama.
- Akses list, rincian, token dan pengajuan tetap hanya akun aktif Admin, Manager, Employee, Supervisor. Freelance ditolak server.

## Penyimpanan dan ERD

Migration `2026_11_25_000001_create_markaz_sync_requests.php` menambah:

1. `markaz_sync_requests`: platform, pengaju (`requested_by`), dataset, periode, cycle, status, waktu pengajuan/mulai/selesai.
2. `markaz_sync_request_units`: hubungan ke permintaan, dataset/periode pekerjaan, status, `dispatched_at`, waktu mulai/selesai.
3. `sync_logs.request_unit_id`, nullable: menghubungkan setiap attempt ke pekerjaan yang sama. Log rutin, rekonsiliasi, dan backfill command boleh tetap null.

ERD utama diperbarui di `docs/database/simarsel-erd.dbml`. Tidak ada perubahan schema transaksi, Downloader, promo, atau snapshot. Penghapusan akun mengosongkan `requested_by`; permintaan tetap ada dengan label akun dihapus. Request/unit/log tidak dihapus oleh keberhasilan job atau pagination.

Contoh Transaksi + Downloader untuk 1–7 November membentuk delapan unit: tujuh transaksi harian dan satu rentang Downloader. Retry menambah log attempt, bukan unit. Progres dihitung dari status unit: total, sukses, dan gagal; tidak ada counter duplikat pada tabel request.

## Pengajuan bersamaan dan keandalan antrean

- Backend mengunci row `platforms` dalam transaksi sebelum mencari permintaan aktif dan membuat request + unit. Semua jalur pengajuan form memakai mekanisme yang sama.
- Unit tersimpan berfungsi sebagai outbox. Pendaftaran unit dan pengiriman seluruh queue tidak dianggap satu keberhasilan tanpa pemeriksaan.
- Dispatcher mengunci request lalu unit. Push database queue memakai `beforeCommit`, lalu `dispatched_at` disimpan dalam transaksi yang sama. Queue manual harus memakai **koneksi database yang sama** dengan tabel request; konfigurasi berbeda ditolak. Konfigurasi queue existing dengan `DB_QUEUE_CONNECTION` kosong menggunakan database aplikasi.
- Deduplikasi manual request berasal dari lock row unit dan `dispatched_at` yang commit bersama queue. Reservasi cache unique antar rentang milik job rutin tidak dipakai untuk melewati unit manual; setiap job manual memiliki identity `manual-request-unit:<id>`. Lock eksekusi platform/dataset dan limiter HTTP tetap berlaku.
- Jika pengiriman queue gagal, API mengembalikan 503 dengan ID permintaan yang sudah tersimpan dan pesan aman; tidak mengaku antrean berhasil. Worker belum mengakses Markaz. Pengguna dapat memeriksa permintaan tersebut tanpa mengajukan duplikat.
- Scheduler `markaz-manual-requests` berjalan setiap menit, melakukan expiry dan mengantrekan kembali unit yang belum memiliki `dispatched_at`. Ini tidak melakukan HTTP Markaz dan tidak mengaktifkan scheduler rutin.
- Deadline manual tetap enam jam sejak permintaan dibuat. Job yang sudah berjalan mendapat grace sesuai timeout/`retry_after` existing. Expiry menutup unit yang tertinggal agar platform tidak terkunci selamanya ketika worker/antrean terhenti. Expiry juga dijalankan saat pengajuan baru dibuat dan saat daftar atau rincian permintaan dibuka, sehingga scheduler yang tertunda atau berhenti tidak membuat platform terkunci; permintaan yang ditutup karena batas waktu diberi `expired_at` dan ditampilkan sebagai Kedaluwarsa.
- Success unit tercatat bersama finalisasi log sukses. Failure callback menutup hanya log running yang terkait unit tersebut. Progres dihitung ulang dengan lock parent; callback ganda tidak menambah hitungan sukses atau mengganti hasil terminal.
- Permintaan terminal tidak dibuka ulang oleh `queue:retry` atas payload lama. Sesudah penyebab gagal diperbaiki, ajukan permintaan baru untuk tanggal gagal; aturan satu permintaan aktif tetap berlaku.

## API dan tampilan

Petunjuk operator untuk backfill besar (tidak lagi ditulis di halaman Integrasi Markaz): jalankan lewat command developer pada 01.00–04.00 WIB, sync rutin tetap prioritas pertama. Di halaman hanya tampil batas 7 hari kalender dan satu permintaan aktif per platform, berlaku untuk semua akun.

| Endpoint | Fungsi |
|---|---|
| `POST /api/markaz/resync` | Menyimpan permintaan, unit, lalu mencoba pengantrean; respons 202 mencantumkan `request_id` dan jumlah unit. |
| `GET /api/markaz/requests` | Pagination 10 permintaan, filter platform, serta daftar permintaan aktif lintas halaman untuk pengaman form. |
| `GET /api/markaz/requests/{id}` | Rincian unit dan log setiap attempt dengan error yang sudah disunting. |

Di Integrasi Markaz, daftar permintaan berada di bawah form. Pengguna melihat platform, data/periode, pengaju/waktu, status/progres, dan tombol Lihat Rincian. Rincian ditampilkan inline dengan cycle, waktu mulai/selesai, status unit, dan riwayat attempt. Daftar/progres tetap tersedia setelah browser ditutup. Riwayat teknis existing tetap tersedia melalui bagian yang dapat dibuka.

Pemilihan platform yang memiliki request aktif menampilkan pengaju/periode dan tombol Lihat Permintaan. Tombol pengajuan dikunci; validasi backend tetap melindungi dua pengguna bersamaan. Input dipertahankan saat validasi/network error. Error refresh mempertahankan data sebelumnya, tanpa melompati halaman setelah pagination gagal. Polling tetap 30 detik hanya ketika tab aktif dan dokumen terlihat.

## Paket grup pada analisis promo

- `transactions` tetap menyimpan pembeli dan anggota beserta promo mentah sumber.
- `markaz_ref_id` yang sama dengan `markaz_transaction_id`, atau null, merupakan baris pembeli. Ref berbeda merupakan anggota dan tidak menjadi pengganti pembeli jika pembeli belum tersedia.
- Normalisasi penggunaan promo baru hanya dilakukan untuk pembeli. Query shared `promoAnalyzable` mengecualikan anggota sehingga summary, breakdown, pemakaian kode, alert kode belum terdaftar, dan ekspor promo tidak menghitungnya.
- Usage anggota lama tetap dapat tersimpan sebagai histori, tetapi tidak masuk query analisis. Tidak ada penghapusan anggota atau perubahan nominal, Funnel, Source, versioning, snapshot klasifikasi, dan prioritas kode pembeli.

## Daily Metrics

**Ditunda berdasarkan keputusan pengguna.** Tidak ada pencocokan otomatis, scheduler, GUI, maupun tabel hasil Daily Metrics baru. Client endpoint existing tetap tersedia sebagai fondasi. Penarikan data nyata tetap memerlukan verifikasi response, sampel hasil secara manual, dan capacity test; pencocokan otomatis Daily Metrics bukan syarat aktivasi tahap awal.

## Verifikasi

Test meliputi batas 7/8 hari, delapan unit, pembatasan lintas pengguna/platform, antrean nyata, progres success/partial/failed, retry pada unit yang sama, duplikasi callback, expiry, kegagalan dispatch termasuk rollback insert queue, pengantrean ulang, reopening/pagination, otorisasi, pesan error aman, serta hitungan grup dan alert promo.

`tests/Integration/MarkazManualConcurrencyTest.php` hanya boleh dijalankan dengan `DB_CONNECTION=mysql` dan `DB_DATABASE=simarsel_test_manual_*`. Test ini memakai database disposable dan migration reset; jangan diarahkan ke database aplikasi. Dua koneksi nyata membuktikan pengajuan menunggu lock platform dan kemudian menolak request aktif. SQLite tidak membuktikan concurrency MySQL atau sinyal timeout OS.

Hasil verifikasi implementasi:

- Full PHP suite: 1.142 test, 1.139 passed, 3 skipped, 8.704 assertions; tidak ada test gagal. Runner tetap mengembalikan exit code 1 meskipun laporan PHPUnit menyatakan passed, sama seperti baseline lingkungan ini.
- Test terarah Markaz/settings/promo grup/page access: 44 passed, 340 assertions.
- Test integrasi MySQL disposable: 1 passed, 4 assertions. Database sementara sudah dibersihkan; database aplikasi tidak dimigrasikan.
- Frontend: 23 passed. Vite build, Pint, dan `git diff --check` lulus.
- ERD berhasil diparse dengan `@dbml/core` 12.1.0: 30 tabel. Validasi parser bukan pemeriksaan tampilan diagram melalui situs dbdiagram.
- Review source frontend dan detector selesai. Preview browser terhambat timeout browser tool; tampilan desktop/HP dan interaksi visual belum terverifikasi.
- Tidak ada live import. Kapasitas server, koneksi Markaz nyata, serta perilaku worker di deployment tetap perlu diverifikasi sebelum aktivasi.
