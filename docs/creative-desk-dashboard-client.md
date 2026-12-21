# CreativeDesk Dashboard API Client & Shared Filter Contract (SAV-17)

Modul client frontend untuk halaman Dashboard CreativeDesk (`resources/js/pages/creativedesk/api.js` dan `resources/js/pages/creativedesk/filter-contract.js`), mengikuti kontrak backend `SAV-16` di [docs/api/creative-desk-dashboard.md](api/creative-desk-dashboard.md).

## 1. Cara Pakai

```js
import { describeError, fetchDashboard, fetchFilterOptions } from './api';

// Ambil master opsi filter & periode default (GET /api/creative-desk/dashboard/filters)
const options = await fetchFilterOptions();

// Panggil endpoint panel Dashboard dengan filter bersama (GET /api/creative-desk/dashboard/<path>)
try {
    const deadlines = await fetchDashboard('deadlines', {
        dateFrom: '2026-12-01',
        dateTo: '2026-12-31',
        platformIds: [1],
        types: ['Video'],
    });
} catch (error) {
    const uiError = describeError(error);
    // { kind: 'filter' | 'validation' | 'session' | 'network' | 'server', message, fields }
}
```

- Semua request melewati client `http()` existing (`resources/js/http.js`), sehingga autentikasi sesi Laravel, header CSRF, dan parsing error JSON otomatis ditangani.
- `fetchDashboard(path, filter)` selalu mengembalikan `response.data` (atau `null` jika tidak ada).
- `describeError(error)` menormalkan error ke `{ kind, message, fields }`:
  - `filter`: parameter filter client tidak valid (lemparan `TypeError` bertanda `INVALID_FILTER` dari `toQueryString`, tanpa mengirim request ke server).
  - `validation`: HTTP `422` dari backend (disertai peta `fields`).
  - `session`: HTTP `401` atau `419`.
  - `network`: kegagalan koneksi (error tanpa `status`).
  - `server`: error HTTP lainnya (misalnya `500`).

## 2. Field Filter & Format Parameter Query (`toQueryString`)

Setiap endpoint Dashboard menerima objek filter yang diserialisasi oleh `toQueryString(filter)` menjadi query string berikut:

| Field JS | Parameter Query | Nilai yang Diterima | Catatan |
|---|---|---|---|
| `month` | `month` | `YYYY-MM` (WIB) | Tidak boleh digabung dengan `dateFrom`/`dateTo` |
| `dateFrom` | `date_from` | `YYYY-MM-DD` (WIB) | Diteruskan ke backend apa adanya jika terisi (termasuk tanpa `dateTo`, agar backend mengembalikan `422`) |
| `dateTo` | `date_to` | `YYYY-MM-DD` (WIB) | Diteruskan ke backend apa adanya jika terisi (termasuk tanpa `dateFrom`, agar backend mengembalikan `422`) |
| `platformIds` | `platform_ids[]` | `number[]` (`platforms.id`, mis. `1`) | Duplikat dibuang |
| `types` | `types[]` | `'Video' \| 'Carousel' \| 'Singlepost'` | Duplikat dibuang |
| `statuses` | `statuses[]` | `string[]` (`options.id`, mis. `creative:1`) | Duplikat dibuang |
| `divisionIds` | `division_ids[]` | `number[]` (`divisions.id`) | Duplikat dibuang |
| `picIds` | `pic_ids[]` | `number[]` (`accounts.id`) | Duplikat dibuang |

Aturan serialisasi:
- Nilai `null`, `undefined`, string kosong `''`, atau array kosong tidak dikirim (berarti `"Semua"`).
- Nilai duplikat dalam array dibuang menggunakan `Set` karena backend menolak duplikat (`distinct`, HTTP `422`).
- Kombinasi `month` bersama `dateFrom`/`dateTo` langsung melempar `TypeError` dengan `code: 'INVALID_FILTER'`. Jika hanya salah satu dari `dateFrom` atau `dateTo` yang terisi, parameter tetap dikirim ke backend agar validasi dilakukan di server (`422`).

## 3. Bentuk Hasil `mapFilterOptions(data)`

`fetchFilterOptions()` memetakan `data` dari `GET /api/creative-desk/dashboard/filters` tanpa mengubah definisi nilai atau menghitung ulang metrik:

```js
{
    platforms: [{ value: 1, slug: 'jadiasn', label: 'JADIASN' }],
    types: [{ value: 'Video', label: 'Video' }],
    statuses: [{ value: 'creative:1', label: 'Belum diedit' }],
    statusLabel: 'Status Produksi',
    divisions: [{ value: 1, label: 'Creative' }],
    pics: [
        {
            value: 5,
            label: 'Nama PIC Produksi',
            isActive: true,
            divisionId: 1, // atau null
            division: 'Creative', // atau null
        },
    ],
    defaults: {
        mode: 'current_month',
        timezone: 'Asia/Jakarta',
        month: '2026-12',
        date_from: '2026-12-01',
        date_to: '2026-12-31',
        start_at: '2026-12-01T00:00:00+07:00',
        end_at: '2026-12-31T23:59:59+07:00',
    }, // atau null
}
```

## 4. Perubahan kontrak (SAV-55 review)

Penyelarasan kontrak client `filter-contract.js`:
- Field JS `editorIds` -> `picIds`
- Query string `editor_ids[]` -> `pic_ids[]`
- Opsi hasil `mapFilterOptions()` key `editors` -> `pics` (dipetakan dari `data.pics`)
