# Eksekusi Markaz — Tahap 4

Implementasi melanjutkan tahap 1–3 pada branch yang sama, mengikuti rancangan v2.2. Tidak ada live request, aktivasi scheduler, atau perubahan schema. Referensi kontrak yang sudah tidak tersedia di dev tetap dicatat dalam dokumen client tahap 1.

Pembaruan tahap 5: job rutin/finalisasi kini mengaktifkan [penerbitan snapshot](markaz-snapshots.md) melalui callback success di dalam lock unit. Job manual/backfill default tidak menerbitkannya. Batas tahap 4 di bawah mencatat kondisi saat tahap tersebut diserahkan.

## Scheduler dan rollout

- `markaz-hourly`: setiap awal jam WIB. Transaksi mengambil kemarin–hari ini berdasarkan tanggal dibuat, seluruh status. Downloader mengambil hari ini.
- `markaz-finalize`: setiap pukul 03.00 WIB. Kedua dataset mengambil H-2 sampai H-1 secara inklusif.
- `MarkazSyncDispatcher` membekukan rentang dan cycle sebelum job diantrekan. Job membawa cycleAt sebagai jam cycle; job selesai tidak mengubahnya menjadi jam selesai. Penerbitan snapshot dan pencatatan cycle lengkap lintas unit dikerjakan pada tahap 5.
- `MARKAZ_SYNC_ENABLED=false` adalah default. Saat nonaktif, scheduler tidak membuat job.
- `MARKAZ_PLATFORMS=jadiasn` memilih satu platform dari master; daftar dipisah koma memperluas rollout; `*` memilih seluruh master. Daftar kosong/tidak dikenal ditolak ketika integrasi diaktifkan. Tidak menambah kolom aktif pada tabel platform.

Nama/cron/timezone scheduler dan dispatch range diuji tanpa memanggil API nyata.

## Queue dan worker

Job `SyncMarkazUnit` menggunakan koneksi database queue khusus `markaz`, tabel jobs existing, dan antrean `markaz-sync`. Konfigurasi queue modul lain tidak berubah. Payload hanya berisi ID platform, dataset, rentang, trigger, cycle, dan ID eksekusi; tidak menyertakan token atau data customer.

Deployment berikutnya memerlukan satu worker Markaz yang dikelola process supervisor. Perintah worker yang sesuai:

```bash
php artisan queue:work markaz --queue=markaz-sync,markaz-manual,markaz-reconcile,markaz-backfill --timeout=900
```

Scheduler dan worker dijalankan oleh pengelola proses, bukan manual. Unit systemd siap pakai ada di `deploy/systemd/`: `simarsel-markaz-scheduler.service` menjalankan `schedule:work` (menggantikan cron `schedule:run`) dan `simarsel-markaz-worker.service` menjalankan perintah worker di atas. Keduanya `enable`d agar menyala bersama server dan memakai `Restart=always` dengan jeda 5 detik, sehingga proses yang berhenti atau di-kill hidup lagi sendiri. Sesuaikan `User` dan `WorkingDirectory` sebelum dipasang. Jangan mengaktifkan integrasi sebelum URL, token, kontrak response, serta akses cache/database diverifikasi. Tidak ada perintah worker/scheduler yang dijalankan terhadap database aplikasi selama pengembangan ini.

Timeout per job 900 detik, lock unit 930 detik, dan retry_after koneksi queue 960 detik. Urutan ini mencegah queue menawarkan kembali job yang masih sah berjalan. PHP CLI worker harus memiliki ekstensi pcntl untuk mendukung timeout Laravel; konfigurasi eksekusi ditolak jika ekstensi tersebut tidak tersedia. HTTP timeout dibatasi 1–60 detik, connect timeout tidak boleh lebih besar dari timeout. Nilai default tetap 30 dan 10 detik.

Angka timeout/TTL/retry adalah batas teknis awal, bukan hasil capacity test. Jika satu unit tidak selesai dalam 900 detik, job harus gagal, dicatat, lalu ukuran unit dievaluasi; jangan menaikkan timeout tanpa menyesuaikan lock TTL dan retry_after bersama-sama.

## Tanda aktif scheduler dan worker

- Scheduler menulis tanda aktif setiap menit lewat task `markaz-heartbeat`. Worker menulisnya pada setiap putaran antrean dan di sekitar setiap job, paling sering sekali per 15 detik. Tanda disimpan di cache bersama yang sama dengan lock Markaz.
- `GET /api/markaz` mengembalikan `queue.scheduler` dan `queue.worker` masing-masing `{alive, seen_at}`. Scheduler dianggap berhenti bila tandanya lebih lama dari `MARKAZ_SCHEDULER_STALE_SECONDS` (default 180), worker bila lebih lama dari `MARKAZ_WORKER_STALE_SECONDS` (default 120). Worker yang sedang mengerjakan job panjang tetap dianggap aktif selama job masih memegang reservasi dalam batas timeout, karena worker tidak berputar selama job berjalan.
- Halaman Integrasi Markaz menampilkan peringatan terpisah untuk tiap proses yang berhenti dan menghilangkannya setelah tanda aktif kembali segar.

## Permintaan manual yang kedaluwarsa

Aturan enam jam yang ada dipakai ulang. `MarkazManualRequestService::expire()` kini juga dijalankan saat pengajuan baru dibuat dan saat daftar atau rincian permintaan dibuka, tidak hanya oleh scheduler. Karena itu permintaan yang macet tidak lagi memblokir platform ketika scheduler tertunda atau berhenti. Status tetap `failed` atau `partial` dan log kegagalan tetap ada; kolom `expired_at` menandai bahwa penyebabnya batas waktu, dan UI menampilkannya sebagai **Kedaluwarsa**.

Respons 401/403 dari Markaz dicatat dengan alasan `token_rejected` dan ditampilkan sebagai pesan token kedaluwarsa dengan instruksi memperbarui token.

## Pencegahan duplikasi dan overlap

1. Job rutin memakai `ShouldBeUnique` dengan identitas platform + dataset + from + to; trigger/cycle tidak melewati reservasi queued/running/released. Dispatcher rutin memakai static `SyncMarkazUnit::dispatch(...)`. Permintaan manual yang tercatat memakai identity unit, lock row, dan transaksi bersama database queue sebagaimana [manual requests](markaz-manual-requests.md). Job histori mempertahankan reservasi dan prioritas tahap 7. Jangan melewati pengaman masing-masing jalur saat dispatch.
2. Reservasi unique dilepas oleh handler Laravel setelah success/failed dan dipertahankan selama release/retry. Batas unique reservation 24 jam mencegah lock tertinggal selamanya.
3. Lock service memakai platform + dataset, tanpa trigger/rentang. Semua rentang dataset/platform yang sama diserialkan, termasuk rentang berbeda yang beririsan. Ini lebih konservatif daripada lock per rentang dan melindungi pemanggilan service di luar job juga.
4. Lock HTTP global memastikan hanya satu request Markaz aktif dalam satu waktu, bahkan jika worker tambahan salah dijalankan. Lock dilepas melalui finally; owner lock mencegah pelepasan lock milik proses lain.
5. Satu worker tetap konfigurasi operasional utama. Pemanggilan service panjang harus melalui job dengan timeout terkontrol; direct call yang berjalan melewati TTL lock tidak dijamin oleh pengaman ini.

## Shared rate limit dan Retry-After

- `MarkazExecutionGuard` menghitung maksimal 60 percobaan request dalam jendela berjalan 60 detik untuk hash API key yang sama. Percobaan yang error tetap menghabiskan anggaran request.
- Reservasi anggaran dan request HTTP berada di bawah lock yang sama, sehingga dua pemanggil tidak dapat sama-sama melewati batas dengan membaca counter lama.
- Key token tidak disimpan mentah di cache key; digunakan SHA-256. Client token kandidat untuk Settings ikut memakai pengaman yang sama.
- HTTP 429 menyimpan cooldown bersama. Worker/caller lain dengan key sama tidak melakukan HTTP sebelum waktu cooldown habis.
- Retry-After detik dan HTTP-date didukung. Jika header tidak valid/tersedia, cooldown awal 60 detik. Cooldown dimulai ketika respons 429 diterima, bukan saat request dimulai.

Gunakan cache database atau Redis yang sama di seluruh worker dan scheduler. `MARKAZ_CACHE_STORE=database` tersedia di env example. Dispatcher/job menolak cache array/file/null dan retry_after yang tidak aman. Scheduler onOneServer juga memerlukan CACHE_STORE bersama pada deployment multiserver. Jangan menghapus shared cache ketika job masih berjalan karena lock dan counter ada di dalamnya.

## Retry bertingkat dan kegagalan permanen

- Client mencoba request yang sama maksimal 3 kali untuk connection failure, 429, 5xx, atau contention lokal. Backoff awal 5 dan 10 detik; Retry-After valid mengalahkan backoff.
- Client tidak tidur lebih dari 60 detik sekaligus; jika Retry-After lebih besar, exception diteruskan agar job dapat release tanpa menahan worker lama.
- Kesalahan 400/401/403, unknown platform, token/config invalid, response invalid, serta record invalid tidak diulang otomatis terus-menerus. Job ditandai failed.
- Sesudah retry client habis, job boleh mengulang unit maksimal 3 percobaan gagal akibat API; total upaya HTTP per halaman tetap dibatasi oleh kedua lapis tersebut. Backoff unit 30 kemudian 120 detik, atau Retry-After jika tersedia.
- Unit transaksi yang diulang selalu mulai halaman 1. Log setiap attempt mempertahankan success/partial/failed dan halaman commit sebelumnya tidak dihapus.
- Contention lock/local quota mengantre ulang tanpa menghabiskan anggaran kegagalan jaringan. Semua penundaan tetap dibatasi deadline 6 jam sejak job didaftarkan. Deadline ikut diserialisasi; release tidak memperpanjangnya.
- Unexpected error tetap diteruskan untuk penanganan failure Laravel, dibatasi maxExceptions=3 dan deadline yang sama. QueryException dipertahankan sebagai error infrastruktur dengan SQLSTATE, tetapi SQL, binding, dan pesan driver yang dapat memuat customer disunting sebelum masuk failed_jobs. Tidak dikonversi menjadi response success/business error.
- `failed_jobs` existing menyimpan kegagalan akhir untuk penanganan operasional. Retry manual job yang deadline-nya sudah lewat memerlukan pendaftaran unit baru; `queue:retry` saja tidak memperpanjang deadline payload.

## Log attempt dan timeout

Callback onStarted menghubungkan runId job ke ID log attempt di shared cache. Jika worker timeout dan Laravel memanggil failed callback, hanya log milik job itu yang ditutup: partial jika sudah ada record diterima, failed jika belum ada. Log unit lain tidak diubah.

Jika proses mati mendadak sebelum callback failure, saat job yang sama mulai attempt berikutnya, log running lamanya ditutup sebelum mapping ke log baru. Cache mapping disimpan 24 jam. Kematian proses setelah mapping/cache dihapus secara eksternal tidak dapat dipastikan pulih otomatis oleh mekanisme ini; pemeriksaan operasional tetap diperlukan.

## Batas tahap ini

Rekonsiliasi mingguan dan backfill berjendela 01.00–04.00 tersedia pada [tahap 7](markaz-history.md), termasuk prioritas queue, resume histori sejak 2024, dan command backfill. Job rutin tetap memakai deadline enam jam. Histori memakai `SyncMarkazHistoryUnit` dengan deadline lebih panjang, pemeriksaan jendela setiap attempt, serta counter retry yang bertahan lintas malam; tidak mengubah aturan sync rutin.

Penerbitan snapshot tersedia pada tahap 5. Tidak ada hasil partial atau job failed yang diterbitkan sebagai cycle lengkap. UI pengelolaan dan manual resync tersedia pada tahap 6; lihat `docs/markaz-settings.md` untuk akses, validasi, dan monitoring.

## Verifikasi

Test memakai HTTP fake, Sleep fake dengan waktu Carbon bergerak, shared cache database pada SQLite, dan database queue nyata dalam proses test. Mencakup sliding window, cooldown, token berbeda, lock HTTP/unit, retry bounded, unique queue, rollout, H-2/H-1, schedule WIB, queue serialization/consumption, failed_jobs, dan penutupan log timeout.

Test tersebut belum membuktikan concurrency lintas proses/server, perilaku lock MySQL/Redis production, sinyal timeout OS, atau durasi cycle nyata. Hal itu diuji di integration environment aman sebelum aktivasi.

Hasil 24 November 2026: full suite melaporkan 1.081 test, 1.078 passed, 3 skipped, 8.296 assertions, tanpa failure. Runner tetap mengembalikan exit code 1 meskipun ringkasan passed; tidak diklaim exit-code clean. Tiga test concurrency promo memerlukan lingkungan MySQL yang sesuai. Pemeriksaan akhir terfokus lulus 141 test / 704 assertions; Pint dan diff check juga lulus.
