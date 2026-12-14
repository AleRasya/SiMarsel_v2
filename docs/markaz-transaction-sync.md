# Transaction Sync — Tahap 2

Implementasi tahap ini melanjutkan client tahap 1 pada branch yang sama, sesuai instruksi pengguna. Acuan: rancangan penarikan v2.2 dan jawaban IT Markaz per 12 November 2026. Tidak ada perubahan schema atau endpoint/frontend baru.

Pembaruan: [tahap 4](markaz-execution.md) sudah menambahkan lock service, retry request/job, dan scheduler. Bagian batas tahap di bawah menjelaskan cakupan saat tahap 2 diserahkan; ketentuan eksekusi terkini mengikuti dokumen tahap 4. Callback opsional onStarted dipakai job untuk menghubungkan log attempt dan menangani timeout.

[Tahap 5](markaz-snapshots.md) menambahkan callback onCompleted untuk menerbitkan snapshot sebelum lock unit dilepas. Status success dan penerbitan di-finalisasi atomik; kegagalan callback menghasilkan partial dan tidak meninggalkan snapshot lengkap baru.

## Cara menggunakan service

`TransactionSyncService::sync(Platform $platform, string $from, string $to, string $trigger = 'manual', int $perPage = 1000)` menjalankan satu unit platform dan rentang tanggal dibuat, maksimal 31 hari inklusif. Platform harus model master yang tersimpan. Trigger hanya manual/scheduler. Service ini dipanggil oleh job pada tahap berikutnya, belum diekspos melalui form/command.

Seluruh halaman diminta berurutan, selalu mulai halaman 1 ketika unit dijalankan ulang. Request tidak memakai filter status. Metadata total/last_page harus tetap sama selama unit; ID berulang lintas halaman atau metadata berubah membuat unit gagal/partial. Ini mendeteksi sebagian masalah pagination berubah saat sumber terus diperbarui, tetapi bukan jaminan consistent snapshot pada database sumber. API tidak menyediakan pembacaan historis tepat pada waktu cycle.

## Penyimpanan per halaman

1. Validasi seluruh record halaman dan mapping tanpa menulis data terlebih dahulu.
2. Simpan satu halaman dalam transaksi database. Identity adalah platform_id + markaz_transaction_id; trx_id boleh berubah dan tidak menjadi key.
3. Normalisasi promo secara eksplisit dalam transaksi yang sama. Observer dilewati oleh saveQuietly agar tidak lebih dulu menafsirkan teks mentah sebagai satu kode.
4. Commit halaman dan perbarui progress log. Halaman berikutnya baru diambil setelahnya.
5. Bila halaman berikutnya gagal, halaman yang telah commit tetap ada. Log partial jika sudah ada halaman commit, failed jika belum ada.
6. Exception tetap dilempar agar job bisa menentukan retry; error tidak dikembalikan sebagai success. Log hanya mencatat nomor halaman dan reason aman. Unexpected error tidak disamarkan menjadi business error.

Kegagalan pada record/normalisasi mana pun membatalkan seluruh halaman tersebut, termasuk perubahan transaksi dan usage promo. Record lokal yang tidak terlihat pada response tidak dihapus. Unit kosong yang valid dapat success tanpa menghapus histori lokal.

`records_fetched` adalah jumlah record pada halaman yang diterima valid oleh client, termasuk halaman yang kemudian gagal mapping. `records_created` dan `records_updated` hanya menghitung hasil commit. Updated menghitung perubahan field sumber/report pada baris existing; penarikan identik yang hanya memperbarui synced_at tidak dihitung sebagai perubahan data sumber.

## Mapping dan validasi

- id positif menjadi markaz_transaction_id; customer_id dan ref_id nullable disimpan apa adanya setelah konversi integer aman. ref_id yang sama dengan id tetap transaksi biasa; tidak menghapus atau menggabungkan baris anggota.
- created_at wajib valid dan berada dalam tanggal unit menurut WIB. Format yang diterima: `Y-m-d H:i:s` atau ISO 8601 dengan offset dan presisi detik. Offset dikonversi WIB. Waktu lokal insert tidak menggantikan tanggal sumber.
- status/effective_status nullable atau tidak dikirim berarti null. Nilai selain 0–4 ditolak. Status laporan menggunakan effective_status, lalu source_status; 0 bukan nilai kosong.
- is_claim_coupon wajib diberikan dengan boolean atau 0/1. Missing/null tidak diam-diam menjadi false. Nilai sumber true maupun false memperbarui nilai lama.
- nominal, net_nominal, product_price, admin_fee, voucher_discount wajib numerik sesuai decimal(15,2); presisi berlebih atau nilai yang tidak tersedia ditolak, bukan dibulatkan/dihitung sendiri secara diam-diam.
- product_type hanya Perdana, Perpanjangan, atau null. Teks/kontak dibatasi sesuai schema dan tidak dipakai sebagai identity.
- Label status_message dan field lama markaz_user_id tidak disimpan. Field API lain yang tidak dipetakan diabaikan.

## Status dan tanggal bayar

paid_date sumber valid disimpan di markaz_paid_at. Strip, null, dan string kosong menjadi null di markaz_paid_at. Tanggal nonkosong yang tidak valid membatalkan halaman.

Jika status laporan Success dan sumber membawa tanggal bayar valid, paid_date/paid_time laporan diperbarui ke tanggal/jam terbaru. Jika sumber kosong atau status bukan Success, tanggal laporan valid sebelumnya dipertahankan. Success baru tanpa tanggal bayar tetap Success tetapi paid_date/paid_time kosong.

Success menjadi Failed memperbarui status baris yang sama. Query successful/promoAnalyzable yang sudah ada tidak lagi memasukkannya; tanggal laporan tersimpan tidak menjadikannya Success. Tidak membuat transaksi pengurang atau menghitung ulang omzet tersimpan karena laporan membaca current state.

## Promo

- `transactions.promo_code` menyimpan daftar JSON yang telah dinormalisasi (huruf kapital dan tanpa spasi di tepi). Posisi kosong di tengah daftar dipertahankan. Sync dan observer menormalisasi penggunaan dari daftar tersimpan yang sama.
- `promo_codes` dari API diprioritaskan. Jika field itu tidak ada, parser menerima `promo_code` sebagai cadangan (daftar JSON, kode polos, atau kosong). Kode polos seperti `1E2` tetap dibaca sebagai teks. Respons tanpa kedua field ditolak. Daftar kosong JSON `[]` yang dikirim secara eksplisit menghapus penggunaan yang tidak berlaku pada transaksi Success. Objek JSON seperti `{}` atau `{"0":"HEMAT"}` ditandai sebagai anomali dan penggunaan valid sebelumnya tetap tersimpan.
- Pertahankan posisi kosong di awal, urutan, serta snapshot kode dan klasifikasi existing. Pencocokan huruf mengikuti PromoCode::normalizeCode.
- Lebih dari dua kode, struktur promo tidak valid, atau kode melebihi batas penyimpanan ditandai promo_code_anomaly. Transaksi dengan data lain yang valid tetap disimpan. Histori valid tidak dibuang dan tidak berubah menjadi transaksi tanpa promo.
- PromoCodeUsageService menyediakan normalizeFromMarkaz untuk daftar hasil parsing. Parser shared kini mengenali JSON array dalam teks agar reprocessing observer tetap memahami raw JSON yang disimpan.
- Pending tidak membentuk usage; perubahan menjadi Success memproses usage. Success menjadi Failed mempertahankan histori usage, sementara query analisis mengecualikannya.
- Klaim dan anggota grup tetap disimpan sebagai fakta sumber. Tahap ini tidak mengubah definisi agregasi modul lain.

## Batas tahap ini

Belum ada retry otomatis, shared rate limiter, lock antarunit/worker, scheduler, atau penerbitan snapshot. Partial tidak pernah menghasilkan snapshot dari service ini. Dashboard yang sedang dikembangkan harus membaca cycle lengkap pada integrasi berikutnya, bukan langsung menafsirkan tabel yang sedang diperbarui sebagian sebagai data lengkap.

Jangan menjalankan live import sebelum tahap pengaturan eksekusi tersedia. Unique key dan transaksi per halaman melindungi konsistensi penyimpanan; SQLite test tidak membuktikan perilaku MySQL row lock, worker overlap, atau kapasitas produksi. Response test sintetis; contoh response API terbaru dan status rilis tetap harus diverifikasi sebelum request nyata.

## Test

Test mencakup penarikan berulang, perubahan trx_id, identity sama di platform lain, multi-page, partial lalu rerun dari halaman 1, kegagalan pemrosesan promo yang membatalkan halaman, metadata berubah, ID duplikat, timestamp WIB, perubahan tanggal bayar, status 0/fallback/kosong, Success ke Failed, klaim/grup, input invalid, dan perlindungan snapshot promo termasuk yang sengaja kosong. Regresi modul promo dijalankan karena parser shared berubah.

Hasil verifikasi 24 November 2026:

- Focused final Markaz + Promo + PromoCode: 248 test, 245 passed, 3 skipped, 2.208 assertions.
- Full suite: 1.028 test, 1.025 passed, 3 skipped, 7.893 assertions; laporan tidak memuat failure. Proses artisan test kembali menghasilkan exit code 1 meskipun ringkasan passed, sehingga tidak diklaim exit-code clean. Test tambahan batas panjang kode pada focused final juga lulus.
- Tiga test promo concurrency membutuhkan MySQL dengan kondisi koneksi/row lock yang sesuai dan dilewati di lingkungan test saat ini.
- Pint, syntax check pada service/mapper, dan diff check lulus.
- Belum ada live request/import Markaz atau verifikasi concurrency MySQL.
