# Markaz API Client — Tahap 1

Client tahap 1 menyediakan transport HTTP dan validasi dasar kontrak. Pengembangan penyimpanan transaksi dilanjutkan pada branch yang sama; lihat [Transaction Sync tahap 2](markaz-transaction-sync.md). Scheduler, job, dan integrasi Dashboard dikerjakan pada tahap berikutnya.

Pembaruan tahap 4: [eksekusi Markaz](markaz-execution.md) kini menyediakan queue, scheduler nonaktif secara default, shared request gate/rate limit, dan retry. Ketentuan operasional terbaru ada pada dokumen tersebut; Dashboard tetap pekerjaan berikutnya.

## Sumber dan hasil pencocokan

- Rancangan Final Penarikan Data Markaz ke SiMarsel v2.2, keputusan 24 November 2026.
- Jawaban Open API Markaz dari IT, per 12 November 2026. Dokumen menyatakan perubahan selesai di kode dan menunggu rilis; belum ada bukti rilis atau request nyata pada tahap ini.
- Schema dan model pada dev: Transaction, Downloader, MarkazApiToken, SyncLog, DashboardSnapshot; normalisasi promo pada TransactionObserver dan PromoCodeUsageService.
- `docs/transaction-dates-coverage.md` yang disebut AGENTS/skill sudah tidak tersedia pada dev. Fixture `tests/Fixtures/contracts/transaction-dates-coverage.json` masih ada, tetapi merupakan kontrak lokal, bukan contoh payload API Markaz. Beberapa keterangannya masih mendahului keputusan terbaru (contoh ref_id milik transaksi biasa dan makna cycle); jangan gunakan sebagai response API.

| Area | IT Markaz | Rancangan / dev | Hasil |
|---|---|---|---|
| Autentikasi | Header Authorization berisi key tanpa Bearer; key 30 hari | Model token encrypted dan hidden | Sesuai; Settings menyusul |
| Identitas transaksi | platform + id | platform_id + markaz_transaction_id unik | Sesuai |
| Identitas pembayar | platform + customer_id | markaz_customer_id | Sesuai |
| Status | 0 Pending, 1 Success, 2 Expired, 3 Failed, 4 Canceled | Effective lalu source, angka 0 valid | Sesuai |
| Seluruh status | Tanpa status, date_by=created | Rancangan normal sync | Sesuai; client tidak mengirim status |
| Tanggal bayar | paid_date adalah waktu perubahan terakhir pada Success; selain itu strip | markaz_paid_at terpisah dari tanggal laporan terakhir | Sesuai; mapping ditangani tahap transaksi |
| Field lama | API masih boleh mengirim label status | status_message dan markaz_user_id dihapus lokal | Tidak perlu menyimpan field tersebut |
| Klaim dan grup | is_claim_coupon, ref_id; ref_id transaksi biasa dapat sama dengan id | Field tersedia | Mapping dan test bisnis tahap transaksi |
| Omzet | net_nominal = nominal - admin_fee | Field tersedia | Sesuai |
| Batas API | 31 / 366 / 92 hari; metrik maks 20 platform | Sama | Divalidasi sebelum request |
| Pagination | Maks 1000; meta.total dan meta.last_page | Ambil per halaman | Client menyediakan satu halaman per call |
| Beban | 60 request/menit/key; satu request bersamaan | Sama | Limiter global dan queue pada tahap eksekusi |
| Jam histori | IT menyarankan 01.00–05.00 | Disepakati 01.00–04.00 | Rentang lebih sempit; tidak bertentangan |
| Intraday | IT menyarankan opsional 1–3 jam | Disepakati setiap jam | Dalam rentang rekomendasi; kapasitas tetap harus diuji |
| Histori | JadiASN sejak 2021; platform lain perlu dicek | Mulai 1 Januari 2024 | Sasaran sesuai; ketersediaan tiap platform belum dibuktikan |
| Daily Metrics | Agregat menurut definisi Markaz | Pembanding untuk rekonsiliasi | Jangan otomatis menyamakan semua metrik sebelum memeriksa klaim/grup/tanggal |

## Konfigurasi

Isi MARKAZ_BASE_URL dengan origin HTTPS backoffice yang dikonfirmasi IT, tanpa `/api`, query, atau credential. Tidak ada hostname default yang ditebak. Timeout awal: koneksi 10 detik dan total 30 detik; keduanya konfigurasi teknis awal, bukan angka dari IT. Redirect tidak diikuti agar key tidak diteruskan ke tujuan lain.

API key diambil dari baris terbaru `markaz_api_tokens`. Jika tidak ada atau kedaluwarsa, request ditolak lokal, tanpa fallback ke key lama. Client tidak mengubah token. Untuk Settings berikutnya, downloader menerima candidateToken agar koneksi dapat dicek tanpa menimpa key aktif. Caller harus memakai platform master yang valid; platform tidak dikenal berbeda dari token ditolak.

## Permukaan client

`App\Services\Markaz\MarkazApiClient` dapat di-resolve dengan dependency injection Laravel:

- `transactionPage(platform, from, to, page=1, perPage=1000)`: satu halaman transaksi berdasarkan tanggal dibuat, seluruh status. Mengembalikan envelope dengan data dan meta; belum memvalidasi/memetakan setiap field transaksi atau menyimpan record.
- `downloader(platform, date, candidateToken=null)`: satu tanggal. Memastikan total integer nonnegatif, tanggal sesuai, dan is_final boolean. Nol pada hari berjalan tetap nilai sah dengan is_final=false; bukan final sehari penuh.
- `downloaderRange(platform, from, to)`: envelope rentang; bentuk per hari dan kelengkapan tanggal divalidasi oleh [Downloader Sync tahap 3](markaz-downloader-sync.md). Bentuk response terbaru tetap perlu dikonfirmasi sebelum live request.
- `dailyMetrics(platforms, from, to)`: envelope agregat; parsing metrik dan pencocokan definisinya dikerjakan pada tahap rekonsiliasi.

Satu pemanggilan mengambil satu halaman atau satu response dataset, tanpa otomatis mengambil halaman berikutnya. Sejak tahap 4, satu request yang transient boleh dicoba maksimal 3 kali melalui shared request gate. Pengulangan unit tetap dimulai dari halaman pertama; detail batas retry, timeout 1–60 detik, dan Retry-After ada di dokumen eksekusi.

## Penanganan kegagalan

`MarkazApiException` membawa reason, httpStatus, dan retryAfterSeconds tanpa response body, key, PII, atau chaining exception request. Connection error/timeout dibungkus sebagai connection_failed. HTTP non-2xx, termasuk redirect, adalah kegagalan. HTTP 200 dengan code 404 adalah unknown_platform. JSON/envelope yang tidak sesuai ditolak. Tidak ada error yang diubah menjadi total nol.

Untuk 429, Retry-After dalam detik atau HTTP-date diterjemahkan ke retryAfterSeconds. Menunggu dan menjadwalkan ulang adalah tanggung jawab job berikutnya. Tanpa Retry-After valid, layer retry harus memakai backoff terbatas, bukan mengulang tanpa jeda.

## Batas verifikasi response

Jawaban IT terakhir menjelaskan field dan batas, tetapi tidak memuat contoh JSON terbaru lengkap. Test menggunakan **response sintetis**, bukan rekaman production. Envelope `status: true, data` mengikuti contoh dokumentasi yang sebelumnya diberikan; client mengharuskan array data dan pagination meta integer. Untuk hasil transaksi kosong digunakan meta.total=0 dan meta.last_page=1. Bentuk/nesting meta, tipe numerik, serta metadata halaman kosong harus dikonfirmasi dari `/base/api-docs` atau sampel terkontrol sebelum aktivasi. Ketidaksesuaian akan gagal eksplisit; tidak dianggap data lengkap.

Belum dilakukan request langsung, pemeriksaan token nyata, live import, test rate limit lintas worker, atau capacity test. Fondasi ini belum boleh dijalankan sebagai sync production sebelum limiter dan penjadwalan dibuat.

## Verifikasi tahap ini

HTTP fakes membuktikan header tanpa Bearer, query seluruh status, halaman eksplisit, kegagalan halaman berikutnya, response nol, 400/401/403/429/5xx/redirect, connection failure, metadata invalid, batas tanggal inklusif, serta token missing/expired/candidate. Test schema membuktikan kontrak penyimpanan yang sudah ada; SQLite tidak membuktikan kapasitas MySQL atau concurrency.

Hasil 24 November 2026: focused suite 51 test lulus (112 assertions), Pint dan diff check lulus. Full suite melaporkan 997 test: 994 lulus, 3 skipped, 7.771 assertions; tidak ada failure dalam laporan. Proses `artisan test` mengembalikan exit code 1 meskipun ringkasan runner menyatakan passed; hasil ini tidak disebut sebagai exit-code clean. Tiga test concurrency promo dilewati karena membutuhkan lingkungan MySQL yang sesuai.
