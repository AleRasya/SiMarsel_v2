# Kontrak API Create Konten: Worksheet CRUD & Validasi per Tipe

Kontrak backend untuk operasi Read daftar konten, Read detail konten, Create konten, dan Update konten pada Worksheet Create Konten (`SAV-11` / `SAV-51`).

Seluruh endpoint berada di bawah grup `creative-desk` dan middleware `auth` existing SiMarsel (**wajib login**). Create mengikuti kewenangan Status Produksi dari `ContentPolicy` (lihat aturan 4). Aturan sesi dan CSRF mengikuti [authentication.md](authentication.md).

## 1. Hasil Audit Existing & Sumber Aturan Validasi (Technical Note 1)

Audit sebelum implementasi pada backend dan UI Worksheet FE di upstream:

- **Model & Relasi (`SAV-36`, `SAV-48`):** `App\Models\Content` sudah menyediakan scope `active()`, `archived()`, `withWorksheetRelations()`, dan `forWorksheet()`, serta relasi ke `Option` (`appOption`, `scriptStatusOption`, `talentStatusOption`, `talentNameOption`, `creativeStatusOption`, `qcStatusOption`) `Account` (`marketingUser`, `pic`, `publisher`), dan `Division` (`picDivision`).
- **Endpoint Workflow Existing (`SAV-39`, `SAV-43`, PR `#198` `SAV-55`):** `ContentWorkflowController` dan `ContentWorkflowService` sudah menangani `GET /contents/{content}/workflow`, `PATCH /pic`, `PATCH /talent`, `PATCH /result-link`, `PATCH /deadline`, `PATCH /creative-status`, dan `PATCH /talent-status`. Seluruh mutasi menggunakan `DB::transaction()` + `lockForUpdate()` dan menolak konten arsip dengan `422`.
- **Kontrak Filter Bersama (`SAV-3` / `SAV-16`):** `App\Support\CreativeDeskDashboardFilter` dan `App\Http\Requests\CreativeDesk\CreativeDeskDashboardFilterRequest` menyediakan kontrak parameter `month` atau `date_from` + `date_to`, `apps[]`, `types[]`, `statuses[]`, `pic_ids[]` (`contents.pic_account_id`), `division_ids[]` (`contents.pic_division_id`) (timezone `Asia/Jakarta`). `WorksheetContentIndexRequest` mewarisi langsung `CreativeDeskDashboardFilterRequest` dan menambahkan `page` + `per_page` tanpa mengubah satu pun file modul Dashboard.
- **Sumber Aturan Form per Tipe:** `docs/create-konten-ui.md` (Bagian 2), `resources/js/pages/create-konten/state.js` (`createEmptyForm`, `validateContentForm`, `buildContentPayload`), dan schema `database/migrations/2026_11_25_100001_create_contents_table.php`.

## 2. Keputusan Desain

1. **Kolom periode filter daftar (`GET /contents`):** menggunakan `contents.created_date` dengan batas half-open `[dateFrom, nextDay)` (memanfaatkan index `contents_created_date_index`, konsisten dengan `CreativeDeskDashboardRepository::applyDatePeriod()`).
2. **Pagination:** mengikuti konvensi `TaskListRequest` (`page` minimal 1, `per_page` 1..100, default 15) dengan `LengthAwarePaginator` Laravel (`data`, `links`, `meta`) ditambah `meta.filter` dan `meta.date_basis = "created_date"`.
3. **Field milik endpoint workflow lain:** ditolak dengan `422` disertai pesan yang menunjuk endpoint yang benar agar aturan bisnis `SAV-12`, `SAV-13`, dan `SAV-55` tidak terlewati atau terduplikasi:
   - Create (`POST /contents`): menolak `pic_account_id`, `pic_division_id`, `published_date`, `talent_name`, `link`, `link_at`, `upload_date`.
   - Update (`PATCH`/`PUT /contents/{content}`): menolak `pic_account_id`, `pic_division_id`, `published_date`, `talent_name`, `link`, `link_at`, `upload_date`, `creative_status`, `talent_status`, serta `type` (immutable).
   - **PIC hanya dapat diubah lewat `PATCH /contents/{content}/pic`**, sehingga penguncian PIC dan divisi PIC selama `Posted` (`ContentWorkflowService::assertPicChangeAllowed()`) berlaku juga untuk Edit Konten.
4. **Status awal saat Create (tanpa hardcode ID/label):** `script_status`, `creative_status`, dan `qc_status` wajib dikirim pada payload dan divalidasi dinamis terhadap tabel `options` berdasarkan `key` masing-masing dengan `archived = false`. `talent_status` opsional khusus `Video` (ditolak `422` pada `Carousel`/`Singlepost`).
   - `creative_status` awal tidak boleh `Ready` atau `Posted` (`422`), karena keduanya mengisi `production_done_at`, `published_date`, dan kredit KPI yang dimiliki `PATCH /creative-status`.
   - Pembuat konten harus berwenang menetapkan status awal tersebut menurut `ContentPolicy::changeCreativeStatus()`: Marketing, Admin, dan Manager bebas; Creative (termasuk Supervisor) sampai `QC`; divisi lain `403`. Divisi dikenali dari `code_division` (`MKT`/`CRT`).
   - Setiap perubahan `script_status` (Create maupun Update) memanggil `ContentWorkflowService::syncScriptReadyAt()`: `script_ready_at` terisi sekali saat status skrip ber-semantic `Ready` dan dikosongkan saat keluar dari `Ready`.
5. **Nomor konten (`type_no`):** opsional (`nullable`, integer >= 1) dan divalidasi unik per `(type, type_no)` mengikuti unique index `contents_type_no_unique`.
6. **Detail & Riwayat (`GET /contents/{content}`):** membaca konten aktif maupun arsip (`200 OK`) dan memuat `assignment_history`, `deadline_history`, `creative_status_history`, serta `published_date_history` (koreksi tanggal publikasi: `from_value`, `to_value`, `user_id`, `actor_fullname`, `at`; terbaru lebih dulu; `[]` bila belum ada koreksi) langsung melalui `ContentWorkflowService::show()` dan `ContentWorkflowResource` tanpa membuat mekanisme History baru.

## 3. Daftar Endpoint

| Method | Endpoint | Route Name | Fungsi |
|---|---|---|---|
| `GET` | `/api/creative-desk/contents` | `api.creative-desk.contents.index` | Daftar konten aktif (`archived = false`) dengan filter SAV-16 & pagination |
| `POST` | `/api/creative-desk/contents` | `api.creative-desk.contents.store` | Membuat konten baru (`Video`, `Carousel`, atau `Singlepost`) |
| `GET` | `/api/creative-desk/contents/{content}` | `api.creative-desk.contents.show` | Detail lengkap konten (aktif maupun arsip) + riwayat workflow existing |
| `PATCH` / `PUT` | `/api/creative-desk/contents/{content}` | `api.creative-desk.contents.update` | Pembaruan parsial field Worksheet konten aktif |

## 4. Aturan Validasi per Tipe Konten

| Field | Video | Carousel | Singlepost | Sumber |
|---|---|---|---|---|
| `title` | Wajib (Create), opsional (Update), string max 5000 | Sama | Sama | Schema `NOT NULL` + FE `validateContentForm` |
| `app` | Wajib (Create), opsi aktif `options.key = 'app'` | Sama | Sama | Schema FK + FE `validateContentForm` |
| `type` | Wajib (Create: `Video`/`Carousel`/`Singlepost`), dilarang diubah saat Update | Sama | Sama | Schema + `docs/create-konten-ui.md` |
| `type_no` | Opsional integer >= 1, unik per `(type, type_no)` | Sama | Sama | Schema `contents_type_no_unique` |
| `created_date` | Opsional `YYYY-MM-DD` (default hari ini WIB) | Sama | Sama | Schema `NOT NULL` |
| `production_start_date` | Opsional `YYYY-MM-DD`/`null`, tanggal rencana mulai produksi (dasar `script_due_date` = H-3 dan `script_late`) | Sama | Sama | PR `#198` (`SAV-55`) |
| `script_status` | Wajib (Create), opsi aktif `options.key = 'script'`; mengatur `script_ready_at` | Sama | Sama | Schema `NOT NULL` FK `options` |
| `creative_status` | Wajib (Create), opsi aktif `options.key = 'creative'` selain `Ready`/`Posted`, sesuai kewenangan divisi; Update lewat `PATCH /creative-status` | Sama | Sama | Schema `NOT NULL` FK + PR `#198` |
| `qc_status` | Wajib (Create), opsi aktif `options.key = 'qc'` | Sama | Sama | Schema `NOT NULL` FK `options` |
| `talent_status` | Opsional (Create), opsi aktif `options.key = 'talent'`; Update lewat `PATCH /talent-status` | Ditolak `422` jika non-null | Ditolak `422` jika non-null | `docs/create-konten-ui.md` + `state.js` |
| `priority` | Opsional (default `priority:1`), opsi aktif `options.key = 'priority'` | Sama | Sama | Schema default + `state.js` |
| `notes` | Opsional string/null max 10000 | Sama | Sama | Schema nullable + `state.js` |
| `sheet` | Opsional object: `concept`, `stages[]`, `caption_tiktok`, `caption_instagram` | Opsional object: `theme`, `slides[]`, `caption_instagram` | Opsional object: `reference`, `visual_hook`, `image_direction`, `body_cta`, `caption_instagram` | `resources/js/pages/create-konten/state.js` |

Key `sheet` milik tipe lain ditolak dengan HTTP `422`.

## 5. Contoh Request & Response

### 5.1 `GET /api/creative-desk/contents`

Query parameter: `month=2026-12` (atau `date_from=2026-12-01&date_to=2026-12-31`), `apps[]=app:1`, `types[]=Video`, `statuses[]=creative:1`, `pic_ids[]=2`, `division_ids[]=1`, `per_page=15`, `page=1`.

Response `200 OK`:
```json
{
    "data": [
        {
            "id": 1,
            "title": "Video Tips Belajar",
            "app": "app:1",
            "app_option": { "id": "app:1", "label": "JadiASN", "semantic": "" },
            "type": "Video",
            "type_no": 1,
            "created_date": "2026-12-07",
            "upload_date": null,
            "creative_status": "creative:1",
            "status_label": "Status Produksi",
            "creative_status_option": { "id": "creative:1", "label": "Script", "semantic": "Script" },
            "pic_division_id": null,
            "pic_division": null,
            "pic_account_id": null,
            "pic_label": "Belum ada PIC Produksi",
            "pic": null,
            "production_start_date": "2026-12-20",
            "script_due_date": "2026-12-17",
            "script_late": false,
            "production_done_at": null,
            "archived": false
        }
    ],
    "links": { "...": "..." },
    "meta": {
        "current_page": 1,
        "per_page": 15,
        "total": 1,
        "date_basis": "created_date",
        "filter": { "mode": "month", "timezone": "Asia/Jakarta", "month": "2026-12" }
    }
}
```

### 5.2 `POST /api/creative-desk/contents`

Request (`Video`):
```json
{
    "title": "Video Tips Belajar",
    "app": "app:1",
    "type": "Video",
    "type_no": 1,
    "script_status": "script:1",
    "creative_status": "creative:1",
    "qc_status": "qc:1",
    "talent_status": "talent:1",
    "production_start_date": "2026-12-20",
    "sheet": {
        "concept": "Tempo cepat 30 detik",
        "stages": [
            { "id": "stage-1", "label": "Hook", "script": "Mulai belajar" }
        ],
        "caption_tiktok": "Caption TikTok",
        "caption_instagram": "Caption IG"
    }
}
```

Response: `201 Created` dengan `WorksheetContentDetailResource` (menyertakan seluruh relasi opsi, `pic`, `pic_division`, `talent`, `sheet`, serta `assignment_history`, `deadline_history`, `creative_status_history`, `published_date_history`).

### 5.3 `PATCH /api/creative-desk/contents/{content}`

Request parsial:
```json
{
    "title": "Judul Diperbarui"
}
```

Response: `200 OK` dengan `WorksheetContentDetailResource` terbaru; field di luar payload tidak berubah.

## 6. Error Response

- `401 Unauthorized`: guest tanpa sesi login.
- `403 Forbidden`: pembuat konten tidak berwenang menetapkan `creative_status` awal (divisi selain Creative/Marketing, atau Creative di atas `QC`).
- `404 Not Found`: `{content}` tidak ditemukan.
- `419 Page Expired`: request tulis tanpa token CSRF valid.
- `422 Unprocessable Entity`: validasi filter/pagination gagal; field wajib kosong; opsi `app`/status/prioritas tidak aktif atau salah `key`; `type` tidak dikenal atau dicoba diubah saat update; `type_no` duplikat pada tipe sama; `talent_status` dikirim untuk non-`Video`; key `sheet` tidak sesuai tipe konten; field milik endpoint workflow lain disertakan; `creative_status` awal `Ready`/`Posted`; `production_start_date` tidak berformat `YYYY-MM-DD`; atau konten berstatus `archived = true` (`"Konten sudah diarsipkan dan tidak dapat diubah."`).

## 7. Skenario Pengujian (`tests/Feature/CreativeDesk/WorksheetContentTest.php`)

- Autentikasi `401` pada seluruh endpoint untuk guest.
- Daftar konten aktif (`archived = false`), tanpa duplikasi walau banyak `events`, seluruh filter SAV-16 individual & kombinasi, data kosong (`[]`), pagination, dan parameter invalid (`422`).
- Detail konten lengkap termasuk PIC Produksi + divisi, Talent, Link Hasil, deadline, label opsi, `sheet`, riwayat existing, konten arsip (`200`), dan tidak ditemukan (`404`).
- Create untuk `Video`, `Carousel`, dan `Singlepost` dengan validasi terpisah per tipe, penolakan opsi arsip/tidak valid, duplikat `(type, type_no)`, cross-type `sheet`, dan field milik endpoint lain.
- Update parsial (`PATCH`/`PUT`), immutability `type`, penolakan field milik endpoint workflow lain, dan proteksi konten arsip (`422` tanpa mengubah DB).
- Edit Konten tidak dapat mengubah PIC; `PATCH /pic` menolak perubahan PIC saat `Posted` dan data PIC tetap.
- `production_start_date` pada Create/Update beserta `script_due_date`/`script_late`, serta siklus `script_ready_at` (terisi sekali, dikosongkan saat keluar dari `Ready`).
- Create menolak status awal `Ready`/`Posted` (`422`), Creative boleh membuat sampai `QC`, dan divisi `OPS` (meski bernama mirip Marketing) ditolak `403`.
- Detail memuat `published_date_history`: koreksi tanggal publikasi 5 → 9 Desember menampilkan tanggal lama, tanggal baru, pelaku, dan waktu perubahan (terbaru dulu), `[]` bila belum ada koreksi, dan riwayat tetap utuh setelah Edit Konten.
