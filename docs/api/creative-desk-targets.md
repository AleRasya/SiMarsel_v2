# Kontrak API Pencatatan Target CreativeDesk

Kontrak backend untuk pencatatan target bersama (`calendar_plans`), pembagian target per divisi (`calendar_plan_divisions`), dan target KPI individu per staff (`kpis`) pada modul CreativeDesk (`SAV-55` review).

Seluruh endpoint berada di bawah middleware `auth` existing SiMarsel (**wajib login** dengan aturan sesi & CSRF mengikuti [authentication.md](authentication.md)), namun akses dibatasi khusus untuk **Supervisor (`code_role = 'SPV'`)** dari divisi Creative (`code_division = 'CRT'`) atau Marketing (`code_division = 'MKT'`).

## 1. Daftar Endpoint

| Method | Endpoint | Route Name | Fungsi |
|---|---|---|---|
| `PUT` | `/api/creative-desk/targets/shared` | `api.creative-desk.targets.shared.upsert` | Simpan atau perbarui target bersama pada `calendar_plans` beserta pembagian per divisi pada `calendar_plan_divisions` |
| `PUT` | `/api/creative-desk/targets/individual` | `api.creative-desk.targets.individual.upsert` | Simpan atau perbarui target KPI individu pada tabel `kpis` |

> **Batas scope (`SAV-55` review):** belum tersedia endpoint daftar (`GET`) maupun hapus (`DELETE`) target, dan pengubahan `calendar_plans.color` berada di luar kontrak ini. Ringkasan target & realisasi KPI per divisi dibaca lewat `GET /api/creative-desk/dashboard/kpi` pada key `data.divisions` ([creative-desk-dashboard.md](creative-desk-dashboard.md)).

## 2. `PUT /api/creative-desk/targets/shared`

Menyimpan target bersama per slot `(app, type, date)` ke `calendar_plans` sekaligus mengganti seluruh pembagian divisi pada slot tersebut di `calendar_plan_divisions` dalam satu `DB::transaction()`. Nilai kolom `calendar_plans.color` yang sudah ada tidak pernah diubah oleh endpoint ini.

### Hak Akses

- **Diizinkan (`Account::isSupervisor()`):** hanya akun aktif login dengan role Supervisor (`SPV`) dari divisi Marketing atau Creative (dikenali hanya lewat `code_division` `'MKT'`/`'CRT'` pada `CreativeDeskDashboardFilter::isMarketingDivision()` / `isCreativeDivision()`, tanpa fallback nama tampilan).
- **Ditolak (`403 Forbidden`):** staff biasa, Admin, Manager, Supervisor divisi lain, atau akun tanpa divisi -> `"Hanya Supervisor divisi Creative atau Marketing yang dapat mengatur target bersama."`.
- **Guest (`401 Unauthorized`):** `"Silakan login terlebih dahulu."`.

### Request Body & Validasi (`422`)

```json
{
    "app": "app:1",
    "type": "Video",
    "date": "2026-12-10",
    "amount": 100,
    "divisions": [
        { "division_id": 1, "amount": 60 },
        { "division_id": 2, "amount": 40 }
    ]
}
```

- `app`: wajib, string, harus ada di tabel `options` dengan `key = 'app'`.
- `type`: wajib, string, salah satu dari `CreativeDeskDashboardFilter::CONTENT_TYPES` (`Video`, `Carousel`, `Singlepost`).
- `date`: wajib, string, format `YYYY-MM-DD`.
- `amount`: wajib, integer `>= 0`.
- `divisions`: wajib dikirim (`present`), berupa array (boleh kosong `[]`).
  - `divisions.*.division_id`: wajib, integer `>= 1`, tidak boleh duplikat (`distinct`), harus merujuk divisi Marketing atau Creative (`divisions` via helper `CreativeDeskDashboardFilter`).
  - `divisions.*.amount`: wajib, integer `>= 0`.

### Aturan Penulisan & Peringatan Non-Blocking

- Apabila total jumlah `divisions[].amount` tidak sama dengan `amount`, data **tetap disimpan** dan response mengembalikan status `200 OK` disertai array `warnings`, misalnya:
  `"Total pembagian divisi (90) tidak sama dengan target bersama (100)."`
- Pengiriman ulang slot `(app, type, date)` yang sama memperbarui `calendar_plans.amount` (tanpa menyentuh `color`) dan mengganti seluruh baris `calendar_plan_divisions` pada slot tersebut.

### Contoh Response `200 OK`

```json
{
    "data": {
        "app": "app:1",
        "type": "Video",
        "date": "2026-12-10",
        "amount": 100,
        "color": "#3A5A40",
        "divisions": [
            {
                "division_id": 1,
                "division": {
                    "id": 1,
                    "code_division": "CRT",
                    "name": "Creative"
                },
                "amount": 60
            },
            {
                "division_id": 2,
                "division": {
                    "id": 2,
                    "code_division": "MKT",
                    "name": "Marketing"
                },
                "amount": 40
            }
        ]
    },
    "warnings": []
}
```

## 3. `PUT /api/creative-desk/targets/individual`

Menyimpan atau memperbarui target KPI individu staff pada tabel `kpis` menggunakan kunci unik `(user_id, kpi_type, app, type, work_date)` dalam satu `DB::transaction()`.

### Hak Akses

- Hanya **Supervisor (`SPV`) divisi Marketing atau Creative** yang diizinkan (`403` jika peran atau divisi aktor tidak sesuai).
- **Supervisor Marketing** hanya boleh mengatur target untuk staff divisi Marketing dengan `kpi_type = 'marketing'` (`403`: `"Supervisor Marketing hanya dapat mengatur target individu untuk staff divisi Marketing dengan kpi_type marketing."`).
- **Supervisor Creative** hanya boleh mengatur target untuk staff divisi Creative dengan `kpi_type = 'creative'` (`403`: `"Supervisor Creative hanya dapat mengatur target individu untuk staff divisi Creative dengan kpi_type creative."`).

### Request Body & Validasi (`422`)

```json
{
    "account_id": 3,
    "kpi_type": "creative",
    "app": "app:1",
    "type": "Video",
    "work_date": "2026-12-10",
    "upload_date": "2026-12-15",
    "amount": 15
}
```

- `account_id`: wajib, integer `>= 1`, harus ada di tabel `accounts`.
- `kpi_type`: wajib, string, salah satu dari `marketing` atau `creative`.
- `app`: wajib, string, harus ada di `options(key = 'app')`.
- `type`: wajib, string, salah satu dari `Video`, `Carousel`, `Singlepost`.
- `work_date`: wajib, string, format `YYYY-MM-DD`.
- `upload_date`: **wajib dikirim**, string, format `YYYY-MM-DD` (kolom `kpis.upload_date` bersifat `NOT NULL` di skema database dan tidak diisi otomatis oleh backend).
- `amount`: wajib, integer `>= 0`.

### Contoh Response `200 OK`

```json
{
    "data": {
        "id": 12,
        "account_id": 3,
        "kpi_type": "creative",
        "app": "app:1",
        "type": "Video",
        "work_date": "2026-12-10",
        "upload_date": "2026-12-15",
        "amount": 15
    }
}
```
