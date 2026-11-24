# Downloader Sync — Tahap 3

Tahap ini melanjutkan client API dan Transaction Sync pada branch yang sama. Acuan: rancangan penarikan v2.2, jawaban IT Markaz per 12 November 2026, serta schema/model Downloader dan SyncLog existing. `docs/transaction-dates-coverage.md` masih tidak tersedia pada dev; keterbatasan referensi ini tercatat pada dokumen client tahap 1.

Pembaruan: [tahap 4](markaz-execution.md) sudah menambahkan lock service, retry request/job, dan scheduler. Batas tahap di bawah mencatat cakupan ketika tahap 3 diserahkan. Callback opsional onStarted kini membantu job menghubungkan log attempt dan menangani timeout.

[Tahap 5](markaz-snapshots.md) menambahkan callback onCompleted. Hasil hari/total/is_final diteruskan ke publisher dalam lock unit; status success dan publikasi di-finalisasi atomik.

## Unit dan hasil sync

`DownloaderSyncService::sync(Platform $platform, string $from, ?string $to = null, string $trigger = 'manual')` menjalankan satu unit platform dan rentang tanggal. Jika to tidak diisi atau sama dengan from, client meminta satu tanggal melalui parameter date. Rentang berbeda menggunakan start_date/end_date dengan batas maksimal 366 hari inklusif.

Platform harus model master yang tersimpan; trigger manual atau scheduler. Tanggal invalid, urutan terbalik, dan rentang terlalu panjang ditolak sebelum request dan sebelum log running dibuat.

Hasil `DownloaderSyncResult` memuat:

- log: SyncLog unit tersebut.
- days: daftar tanggal terurut, masing-masing berisi date, total, dan is_final dari sumber.

is_final tidak dibuang dan tidak ditambahkan ke tabel Downloader. Hasil ini menjadi input untuk publisher snapshot pada tahap berikutnya. Snapshot belum diterbitkan oleh service tahap ini.

## Nol, kegagalan, dan finalitas

| Respons | Tindakan |
|---|---|
| total=0, tanggal benar, is_final=true | Simpan nol; sync success; angka harian final menurut sumber |
| total=0, tanggal benar, is_final=false | Simpan nol sementara untuk hari berjalan; sync success |
| total positif, is_final=false | Simpan angka terbaru; hari masih berjalan |
| HTTP error, timeout/koneksi gagal, platform tidak dikenal | Log failed, lempar exception, jangan ubah total lama |
| Field total hilang/null/negatif atau tipe salah | Tolak response; jangan mengganti total dengan nol |
| Tanggal range hilang, duplikat, atau di luar request | Tolak seluruh response range; jangan membuat baris nol pengganti |

is_final=false tidak berarti request gagal atau sync partial. Angka lengkap untuk cycle dan angka final sehari penuh adalah dua konsep berbeda. Hari yang sudah final juga masih boleh dikoreksi pada rekonsiliasi karena akun dapat dihapus di Markaz.

## Validasi dan penyimpanan

- Setiap tanggal wajib mempunyai total berupa integer nonnegatif dan is_final boolean. Tipe string/float/null tidak dikonversi diam-diam menjadi nol.
- Response rentang harus memuat tepat seluruh tanggal inklusif yang diminta. Urutan boleh berbeda; hasil diurutkan setelah validasi.
- Seluruh response divalidasi terlebih dahulu, lalu disimpan dalam satu transaksi database. Batas 366 hari membuat unit tetap kecil.
- Cari baris melalui platform_id + tanggal kalender, sesuai unique key existing. Gunakan pencocokan tanggal agar date cast SQLite dan DATE MySQL menunjuk hari yang sama.
- Jika baris belum ada, insert. Jika sudah ada, perbarui total. Angka boleh naik, turun, atau menjadi nol. Baris lama di luar platform/rentang unit tidak diubah.
- Kegagalan penyimpanan satu tanggal membatalkan seluruh insert/update unit. Exception infrastruktur tetap diteruskan.

## Log

sync_type=downloader, trigger_type=manual/scheduler. Waktu mulai/selesai, rentang, status, dan hitungan record disimpan melalui SyncLog.

- records_fetched menghitung elemen response sebelum validasi per tanggal; tidak dipakai sebagai bukti lengkap.
- records_created/updated hanya menghitung perubahan yang berhasil commit. Penarikan identik tidak dihitung sebagai update total.
- Normalnya satu request Downloader menghasilkan success atau failed karena penyimpanan unit atomik. Bila data sudah commit tetapi finalisasi log gagal, percobaan penandaan memakai partial dan exception tetap diteruskan; unit tidak dikembalikan sebagai success.
- error_message hanya memuat reason aman, tanpa token atau response body. Error request tidak menghapus tanggal yang sudah tersimpan sebelumnya.

## Batas kontrak dan implementasi

Contoh JSON terbaru untuk mode rentang belum disertakan dalam jawaban IT. Implementasi mengharapkan envelope status/data yang digunakan client, dengan data berupa list `{date, total, is_final}`. Ini adalah kontrak adapter sementara yang perlu dicocokkan terhadap `/base/api-docs` atau sampel terkontrol sebelum aktivasi. Bentuk lain ditolak eksplisit; tidak dianggap sebagai rentang nol yang lengkap.

Belum ada live request/import, retry otomatis, rate limiter lintas worker, scheduler, atau snapshot. Tahap 4 akan mengatur eksekusi bersama transaction/downloader sync. SQLite test tidak membuktikan MySQL row locking, worker overlap, atau kapasitas produksi.

## Test

HTTP fakes mencakup nol final/nonfinal, repeat sync, penurunan total, pemisahan platform/tanggal, HTTP 400/401/429/500, koneksi gagal, invalid JSON/envelope/field, tanggal salah, range hilang/duplikat/out-of-range, rollback penyimpanan, dan tepat 366 hari pada tahun kabisat. Test memastikan data lama tidak diubah pada kegagalan, status log tepat, dan tidak ada snapshot lengkap yang diterbitkan.

Verifikasi 24 November 2026: 166 test relevan lulus, 843 assertions, meliputi seluruh test Markaz tahap 1–3, schema Markaz/snapshot, dan pembaca Downloader pada summary, trend, filter, dan ekspor. Pint, PHP syntax check, dan diff check lulus. Full suite tidak diulang pada tahap ini karena perubahan runtime terbatas pada service baru; tidak ada perubahan schema atau business logic pembaca Dashboard.
