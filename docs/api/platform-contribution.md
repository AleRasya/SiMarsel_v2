# Kontribusi Platform

`GET /api/performance/platform-contribution/transaction-metrics` memakai filter dashboard dengan `preset` wajib, serta mendukung filter platform, rentang tanggal, dan pembanding.

Contoh: `?preset=date_range&date_from=2026-09-01&date_to=2026-09-30&platforms[]=jadiasn`.

Respons `data` berasal dari `PlatformContributionService::transactionMetrics()`, yang juga dipakai ekspor laporan dashboard. Rincian status dan konversi memakai tanggal dibuat. Transaksi berhasil, omzet, dan kontribusi memakai tanggal bayar. Nilai Downloader atau rasio yang belum tersedia dikembalikan sebagai `null`.
