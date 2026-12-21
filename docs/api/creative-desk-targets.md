# Kontrak API Pencatatan Target CreativeDesk

Kontrak backend untuk pencatatan target bersama (`calendar_plans`), pembagian target per divisi (`calendar_plan_divisions`), dan target KPI individu per staff (`kpis`) pada modul CreativeDesk (`SAV-55` review).

Seluruh endpoint berada di bawah middleware `auth` existing SiMarsel (**wajib login** dengan aturan sesi & CSRF mengikuti [authentication.md](authentication.md)), namun akses dibatasi untuk **Admin (`ADM`)** dan **Manager (`MGR`)** divisi apa pun, serta **Supervisor (`code_role = 'SPV'`)** dari divisi Creative (`code_division = 'CRT'`) atau Marketing (`code_division = 'MKT'`).

## 1. Daftar Endpoint

| Method | Endpoint | Route Name | Fungsi |
|---|---|---|---|
| `PUT` | `/api/creative-desk/targets/shared` | `api.creative-desk.targets.shared.upsert` | Simpan atau perbarui target bersama pada `calendar_plans` beserta pembagian per divisi pada `calendar_plan_divisions` |
| `PUT` | `/api/creative-desk/targets/individual` | `api.creative-desk.targets.individual.upsert` | Simpan atau perbarui target KPI individu pada tabel `kpis` |

> **Batas scope (`SAV-55` review):** belum tersedia endpoint daftar (`GET`) maupun hapus (`DELETE`) target, dan pengubahan `calendar_plans.color` berada di luar kontrak ini. Ringkasan target & realisasi KPI per divisi dibaca lewat `GET /api/creative-desk/dashboard/kpi` pada key `data.divisions` ([creative-desk-dashboard.md](creative-desk-dashboard.md)).

## 2. `PUT /api/creative-desk/targets/shared`

Menyimpan target bersama per slot `(app, type, date)` ke `calendar_plans` sekaligus mengganti seluruh pembagian divisi pada slot tersebut di `calendar_plan_divisions` dalam satu `DB::transaction()`. Nilai kolom `calendar_plans.color` yang sudah ada tidak pernah diubah oleh endpoint ini.

### Hak Akses

- **Diizinkan (`Gate 'manage'` pada `App\Policies\ContentPolicy`):** Admin (`ADM`) dan Manager (`MGR`) divisi apa pun, serta Supervisor (`SPV`) divisi Marketing atau Creative (dikenali hanya lewat `code_division` `'MKT'`/`'CRT'` pada `CreativeDeskDashboardFilter::isMarketingDivision()` / `isCreativeDivision()`, tanpa fallback nama tampilan).
- **Ditolak (`403 Forbidden`):** staff biasa, Supervisor divisi lain, atau akun tanpa divisi -> `"Hanya Admin, Manager, atau Supervisor divisi Creative atau Marketing yang dapat mengatur target bersama."`.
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

- `app`: wajib, string, ID persis di tabel `options` dengan `key = 'app'` (peka huruf besar/kecil, mis. `app:1`; varian kapital seperti `APP:1` atau label tampilan seperti `JadiASN` ditolak `422`).
- `type`: wajib, string, salah satu dari `CreativeDeskDashboardFilter::CONTENT_TYPES` (`Video`, `Carousel`, `Singlepost`).
- `date`: wajib, string, format `YYYY-MM-DD`.
- `amount`: wajib, integer `>= 0`.
- `divisions`: wajib dikirim (`present`), berupa array (boleh kosong `[]`).
  - `divisions.*.division_id`: wajib, integer `>= 1`, tidak boleh duplikat (`distinct`), harus merujuk divisi Marketing atau Creative (`divisions` via helper `CreativeDeskDashboardFilter`).
  - `divisions.*.amount`: wajib, integer `>= 0`.

### Aturan Penulisan & Peringatan Non-Blocking

- Apabila total jumlah `divisions[].amount` tidak sama dengan `amount`, data **tetap disimpan** dan response mengembalikan status `200 OK` disertai array `warnings`, misalnya:
  `"Total pembagian divisi (90) tidak sama dengan target bersama (100)."`
- Jika slot tersebut sudah memiliki target individu (`kpis` dengan `work_date` = `date`, `app`, dan `type` yang sama), total target individu per jenis KPI dibandingkan dengan alokasi divisinya setelah penyimpanan. Selisih menghasilkan peringatan (tetap `200 OK`), misalnya `"Total target individu Creative (6) tidak sama dengan alokasi divisi Creative (7)."`. Slot tanpa target individu tidak menghasilkan peringatan ini.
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

- Hanya **Admin, Manager, atau Supervisor (`SPV`) divisi Marketing atau Creative** yang diizinkan (`403` jika peran atau divisi aktor tidak sesuai).
- **Admin dan Manager** boleh mengatur target staff Marketing (`kpi_type = 'marketing'`) maupun staff Creative (`kpi_type = 'creative'`); `kpi_type` yang tidak sesuai divisi akun target ditolak `403` (`"Target individu hanya untuk staff Marketing dengan kpi_type marketing atau staff Creative dengan kpi_type creative."`).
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
    "amount": 15
}
```

- `account_id`: wajib, integer `>= 1`, harus ada di tabel `accounts`.
- `kpi_type`: wajib, string, salah satu dari `marketing` atau `creative`.
- `app`: wajib, string, ID persis di `options(key = 'app')` (peka huruf besar/kecil, mis. `app:1`; varian kapital seperti `APP:1` atau label tampilan seperti `JadiASN` ditolak `422`).
- `type`: wajib, string, salah satu dari `Video`, `Carousel`, `Singlepost`.
- `work_date`: wajib, string, format `YYYY-MM-DD`. Artinya **tanggal slot target** (grain yang sama dengan `calendar_plans.date` dan `calendar_plan_divisions.date`), bukan tanggal pekerjaan aktual. Target dibandingkan dengan realisasi konten berdasarkan bulan deadline (`contents.upload_date`).
- `upload_date` tidak diterima dari klien (diabaikan bila dikirim). Kolom `kpis.upload_date` bersifat `NOT NULL`, sehingga backend mengisinya sama dengan `work_date` agar hanya ada satu acuan periode target.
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
        "amount": 15
    },
    "warnings": [
        "Total target individu Creative (15) tidak sama dengan alokasi divisi Creative (20)."
    ]
}
```

### Peringatan Non-Blocking

Setelah penyimpanan (nilai lama yang diperbarui tidak ikut dihitung), total `kpis.amount` untuk `kpi_type`, `app`, `type`, dan `work_date` yang sama dibandingkan dengan `calendar_plan_divisions.amount` divisi terkait (`creative` -> `CRT`, `marketing` -> `MKT`) pada slot yang sama:

- Total berbeda: `"Total target individu <Divisi> (<total>) tidak sama dengan alokasi divisi <Divisi> (<alokasi>)."`
- Alokasi divisi belum diatur: `"Alokasi divisi <Divisi> untuk slot target ini belum diatur, sehingga total target individu (<total>) belum dapat dibandingkan."`

Data tetap disimpan (`200 OK`). Target tidak diubah otomatis, dan realisasi di atas target tetap diperbolehkan.
```
