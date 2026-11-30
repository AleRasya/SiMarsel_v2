# Cycle Lengkap dan Snapshot — Tahap 5

Tahap ini melanjutkan penarikan dan eksekusi pada branch yang sama. Acuan: rancangan penarikan v2.2, keputusan jam cycle versus waktu selesai, dan struktur dashboard_snapshots existing. Tidak ada perubahan schema atau frontend Dashboard. File docs/transaction-dates-coverage.md dan DBML snapshot terpisah yang lama sudah tidak ada di dev; model/schema, fixture kontrak, dan rancangan v2.2 digunakan sebagai referensi.

## Kapan diterbitkan

Job rutin/finalisasi dari MarkazSyncDispatcher mengaktifkan publishSnapshots. Job manual/backfill default tidak menerbitkan snapshot; ini mencegah penarikan histori membentuk catatan jam masa lalu secara tidak sengaja. Pengaktifan publishing harus diberikan secara eksplisit oleh alur yang memahami cycle.

TransactionSyncService dan DownloaderSyncService memiliki callback opsional onCompleted. Callback baru dipanggil setelah seluruh response/halaman valid dan hasil penyimpanan unit commit. Callback berjalan sebelum lock unit dilepas, sehingga unit berikutnya tidak dapat memperbarui dataset yang sama di tengah pembentukan agregat.

Finalisasi status success, callback publisher, dan waktu selesai akhir berada dalam satu transaksi database. Publisher memakai transaksi tersarang dan parent platform row lock untuk mengamankan pembuatan key baru. Jika agregasi/penerbitan gagal, seluruh snapshot yang dibuat callback dibatalkan; source page yang sudah commit tetap ada dan unit menjadi partial. Error tetap diteruskan ke job. Unit yang failed/partial tidak dapat dipakai langsung oleh publisher sebagai bukti lengkap.

## Bentuk catatan dan cakupan sumber

Snapshot diterbitkan per platform, dataset, satu tanggal, dan cycle. date_from=date_to adalah hari yang direkap; cutoff_at adalah label cycle sebenarnya saat pengambilan, bukan jam historis yang direkonstruksi. Agregat yang diterbitkan hanya untuk tanggal yang inputnya tercakup.

Untuk transaksi, kedua basis tanggal harus dapat dibentuk:

- Total, konversi, dan status berdasarkan tanggal dibuat.
- Pembayaran/omzet berdasarkan tanggal bayar laporan terbaru dari transaksi Success.
- Pembayaran dapat berasal dari transaksi yang dibuat hari sebelumnya, sesuai batas bayar 24 jam Markaz.

Karena itu snapshot transaksi dimulai dari hari kedua rentang created-date yang berhasil ditarik. Unit rutin kemarin–hari ini menerbitkan snapshot hari ini. Finalisasi H-2–H-1 menerbitkan snapshot H-1. Hari pertama unit dan resync created-date satu hari tetap memperbarui current state tetapi tidak otomatis dinyatakan lengkap untuk kedua basis pembayaran. Ini mencegah bootstrap awal menganggap pembayaran lintas hari yang belum diambil sebagai nol.

Koreksi lebih lama dari jendela normal tetap mengikuti rekonsiliasi/manual resync yang disepakati. Data lokal relevan pada hari bayar ikut dihitung, termasuk transaksi yang dibuat sebelum hari snapshot. Row relevan tanpa source ID, tanggal dibuat, atau nominal sumber yang diperlukan membatalkan penerbitan; tidak dikonversi menjadi nol. Baseline histori sejak 2024 dan validasi kecukupannya tetap pekerjaan backfill tahap 7.

Untuk Downloader, semua tanggal hasil unit lengkap dapat diterbitkan. Total dan is_final diambil dari hasil request yang sudah divalidasi, bukan dibaca ulang dari tabel setelah lock dilepas. Hari berjalan dengan is_final=false tetap merupakan hasil cycle yang lengkap; finalitas sehari penuh disimpan terpisah pada payload source_finality per platform/tanggal.

Tahap ini menyediakan snapshot harian. Snapshot rentang arbitrer bulanan/tahunan tidak dinyatakan lengkap hanya karena ada satu unit harian yang sukses. Integrasi Dashboard yang sedang dikembangkan perlu memakai cakupan yang benar; jangan menjumlahkan Pembeli Unik antarhari untuk memperoleh unique sepanjang periode. Tidak ada perubahan filter/tampilan Dashboard pada tahap ini.

## Makna jam cycle

Cycle 14.00 yang selesai 14.08 menyimpan cutoff_at=14.00, recorded_at saat agregat disimpan, dan sync_logs.finished_at pada finalisasi unit. Transaksi yang teramati dibuat/dibayar 14.03 dapat masuk hasil tersebut. Publisher tidak memotong event secara artifisial pada 14.00 karena API membaca current state saat request diproses.

Pembanding membaca cycle yang sama dari catatan sebelumnya. Tidak membangun ulang keadaan lama dari status transaksi terbaru.

## Isi payload transaksi

Publisher menggunakan TransactionAggregationService untuk metrik dasar: total_checkouts, purchase_attempts, claim_checkouts, success_purchases, conversion_percentage, is_provisional, unknown_status_count, success_payments, revenue, nominal_total, average_order_value, dan unique_buyers.

- Revenue memakai net_nominal; klaim dan anggota grup tidak menambah pembayaran/omzet.
- Akun pembayar unik berdasarkan platform + markaz_customer_id. Snapshot hanya menyimpan jumlahnya, bukan ID customer.
- status_breakdown pada payload snapshot mencakup pembelian dan klaim menurut status Markaz.
- purchase_status_breakdown dan claim_status_breakdown menyediakan rinciannya tanpa mengubah pembilang/penyebut konversi.
- unknown_status_count tetap jumlah pembelian tanpa status untuk label Sementara pada konversi. unknown_claim_count dan unknown_total_status_count menyediakan rincian status seluruh transaksi.

Perbaikan yang diperlukan untuk sumber Markaz: TransactionRecord tidak lagi menganggap ref_id yang sama dengan id sendiri sebagai anggota grup. membersOf juga tidak mengembalikan pembeli sebagai anggotanya sendiri. Ref berbeda tetap menunjuk anggota grup sesuai platform. Ini sesuai jawaban IT dan tidak mengubah definisi metrik yang disepakati.

Payload tidak menyimpan nama, email, nomor telepon, token, daftar transaksi, atau daftar identitas pembayar.

## Snapshot lengkap tidak ditimpa

Key tetap platform + dataset + date_from + date_to + cutoff_at. Publisher membaca key yang ada:

- Jika sudah lengkap, kembalikan catatan lama tanpa mengubah payload, recorded_at, atau flag.
- Placeholder incomplete boleh dilengkapi setelah unit benar-benar sukses.
- Jika cycle yang lebih baru sudah lengkap, retry terlambat tidak membuat/melengkapi cycle lama dari current state yang lebih baru.
- Update Eloquent pada model snapshot yang semula lengkap ditolak. Pengaman model bukan trigger database; kode tidak boleh melewatinya dengan raw update/upsert pada snapshot lengkap.
- Pembuatan key baru diserialkan oleh platform row lock dan tetap dilindungi unique constraint database.

Perubahan status, tanggal bayar, atau total Downloader hanya memengaruhi current state dan penerbitan cycle berikutnya.

## Cycle gabungan

`MarkazCycleCoverage::latestComplete(platformIds, from, to, datasets)` mencari cutoff terakhir yang memiliki snapshot lengkap untuk setiap kombinasi platform dan dataset terpilih. Default dataset adalah transactions dan downloaders. ID/dataset duplikat tidak menambah kebutuhan coverage.

Contoh: platform A punya kedua dataset lengkap pada 13.00 dan 14.00; platform B hanya punya keduanya lengkap pada 13.00. Pilihan A+B memperoleh 13.00. Jika B.transactions lengkap 14.00 tetapi B.downloaders partial/missing, hasil tetap 13.00. Jika tidak ada irisan cycle yang lengkap, hasil null, bukan nol dan bukan sekadar minimum jam masing-masing.

Model latestCompleteCutoff existing tetap berfungsi untuk satu dataset. Integrasi yang membutuhkan kedua dataset harus memakai pemeriksaan gabungan. Coverage tidak bergantung pada sync_logs.finished_at saja.

## Verifikasi dan batas

Test menggunakan HTTP fake dan database test disposable. Mencakup job rutin yang menerbitkan kedua dataset, cycle 14.00 dengan observasi 14.08, ref_id=self, pembayaran lintas hari, klaim/status, data nol, partial/rerun, callback failure yang membatalkan publikasi, lock saat agregasi, snapshot immutable, penundaan cycle lama, serta irisan platform/dataset.

Belum ada live import, aktivasi scheduler, verifikasi lock MySQL lintas proses, atau capacity test. Frontend dan query Dashboard baru tetap dikerjakan terpisah.

Hasil 24 November 2026: 181 test terfokus lulus, 944 assertions. Full suite melaporkan 1.097 test: 1.094 passed, 3 skipped, 8.374 assertions, tanpa failure. Runner tetap memberi exit code 1 meskipun ringkasan passed; tidak diklaim exit-code clean. Tiga test concurrency promo memerlukan MySQL dengan kondisi yang sesuai. Pint, PHP syntax check pada publisher/coverage service, dan diff check lulus.
